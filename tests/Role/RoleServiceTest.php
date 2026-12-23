<?php

namespace Vereinshafen\Core\Tests\Role;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Throwable;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Role\UnknownRightException;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\TestRightProvider;
use Vereinshafen\Core\Validation\InvalidNameException;

final class RoleServiceTest extends KernelTestCase
{
    #[Test]
    public function ROLE_03_RoleBundlesRights(): void
    {
        $service = self::service();

        $role = $service->create('Kassenwart', [TestRightProvider::READ]);
        $id = $role->getId();
        self::assertNotNull($id);
        $role = self::reload($id);
        self::assertSame('Kassenwart', $role->getName());
        self::assertSame([TestRightProvider::READ], $role->rightKeys());

        $service->update($role, 'Kassierer', [TestRightProvider::READ, TestRightProvider::MANAGE]);
        $role = self::reload($id);
        self::assertSame('Kassierer', $role->getName());
        self::assertSame([TestRightProvider::MANAGE, TestRightProvider::READ], $role->rightKeys());

        // A stored right of a module that is switched off now survives a change of the rights.
        $kept = AccessFixture::role(self::getContainer(), 'Kassenprüfer', [TestRightProvider::MANAGE, 'gone.audit']);
        $keptId = $kept->getId();
        self::assertNotNull($keptId);
        $kept = self::reload($keptId);
        $service->update($kept, 'Kassenprüfer', [TestRightProvider::READ]);
        self::assertSame(['gone.audit', TestRightProvider::READ], self::reload($keptId)->rightKeys());
    }

    /**
     * @return iterable<string, array{string, string, list<string>, class-string<Throwable>, string|null}>
     */
    public static function invalidInput(): iterable
    {
        yield 'create: blank name' => ['create', '  ', [TestRightProvider::READ], InvalidNameException::class, InvalidNameException::BLANK];
        yield 'create: taken name' => ['create', 'VORSTAND', [TestRightProvider::READ], InvalidNameException::class, InvalidNameException::TAKEN];
        yield 'create: unregistered right' => ['create', 'Jugendwart', [TestRightProvider::READ, 'gone.audit'], UnknownRightException::class, null];
        yield 'update: blank name' => ['update', '', [TestRightProvider::READ], InvalidNameException::class, InvalidNameException::BLANK];
        yield 'update: taken name' => ['update', 'vorstand', [TestRightProvider::READ], InvalidNameException::class, InvalidNameException::TAKEN];
        yield 'update: unregistered right' => ['update', 'Kasse', [TestRightProvider::MANAGE, 'gone.audit'], UnknownRightException::class, null];
    }

    /**
     * @param list<string>            $rightKeys
     * @param class-string<Throwable> $refusal
     */
    #[Test]
    #[DataProvider('invalidInput')]
    public function ROLE_03_InvalidInputIsRefused(string $operation, string $name, array $rightKeys, string $refusal, ?string $reason): void
    {
        $service = self::service();
        $service->create('Vorstand', [TestRightProvider::MANAGE]);
        $kasse = $service->create('Kasse', [TestRightProvider::READ]);
        $kasseId = $kasse->getId();
        self::assertNotNull($kasseId);
        $before = self::stored();

        $thrown = null;
        try {
            if ($operation === 'create') {
                $service->create($name, $rightKeys);
            } else {
                $service->update($kasse, $name, $rightKeys);
            }
        } catch (InvalidNameException|UnknownRightException $caught) {
            $thrown = $caught;
        }
        self::assertInstanceOf($refusal, $thrown, 'The input was accepted or refused for another reason.');
        if ($thrown instanceof InvalidNameException) {
            self::assertSame($reason, $thrown->reason);
        }

        self::entityManager()->clear();
        self::assertSame($before, self::stored());
        $kasse = self::reload($kasseId);
        self::assertSame('Kasse', $kasse->getName());
        self::assertSame([TestRightProvider::READ], $kasse->rightKeys());
    }

    #[Test]
    public function ROLE_10_DeleteEndsGrantsAndGrantableLists(): void
    {
        $container = self::getContainer();
        $service = self::service();
        $hafen = AccessFixture::area($container, 'Hafen');
        $jugend = AccessFixture::area($container, 'Jugend');
        $kasse = AccessFixture::role($container, 'Kasse', [TestRightProvider::READ]);
        $vorstand = AccessFixture::role($container, 'Vorstand', [TestRightProvider::MANAGE]);
        $chef = AccessFixture::role($container, 'Vorsitz', [TestRightProvider::MANAGE]);
        $chef->setGrantable(false, [$kasse, $vorstand]);
        self::entityManager()->flush();
        AccessFixture::grant($container, $kasse, 'member:1', $hafen);
        AccessFixture::grant($container, $kasse, 'member:1', $jugend);
        AccessFixture::grant($container, $kasse, 'member:2', null);
        AccessFixture::grant($container, $vorstand, 'member:1', null);
        AccessFixture::grant($container, $vorstand, 'member:3', $hafen);
        $kasseId = $kasse->getId();
        $vorstandId = $vorstand->getId();
        $chefId = $chef->getId();
        self::assertNotNull($kasseId);
        self::assertNotNull($vorstandId);
        self::assertNotNull($chefId);

        self::assertSame(2, $service->holderCount(self::reload($kasseId)), 'A member holding the role in two areas is not counted once.');
        self::assertSame(2, $service->holderCount(self::reload($vorstandId)));

        $service->delete(self::reload($kasseId));

        $entityManager = self::entityManager();
        $entityManager->clear();
        self::assertNull($entityManager->find(Role::class, $kasseId), 'The role is still there.');
        self::assertSame([['Vorsitz', 'Vorstand'], [TestRightProvider::MANAGE, TestRightProvider::MANAGE]], self::stored(), 'Other roles or their rights changed.');
        $connection = $entityManager->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM core__role_grant WHERE role_id = ?', [$kasseId]), 'A grant of the deleted role is left.');
        $left = $connection->fetchAllAssociative('SELECT principal_key, area_id FROM core__role_grant WHERE role_id = ? ORDER BY principal_key', [$vorstandId]);
        self::assertSame(
            [['member:1', null], ['member:3', $hafen->getId()]],
            array_map(static fn(array $row): array => [(string) $row['principal_key'], $row['area_id'] === null ? null : (int) $row['area_id']], $left),
            'The grants of another role changed.',
        );
        self::assertSame(['Vorstand'], array_map(static fn(Role $role): string => $role->getName(), self::reload($chefId)->grantableRoles()), 'The grantable list still names the deleted role or lost another.');
        self::assertSame([TestRightProvider::MANAGE], self::reload($vorstandId)->rightKeys());
    }

    /** @return array{list<string>, list<string>} names of all roles and all stored role rights, sorted */
    private static function stored(): array
    {
        $connection = self::entityManager()->getConnection();
        $names = array_map(static fn(mixed $name): string => (string) $name, $connection->fetchFirstColumn('SELECT name FROM core__role'));
        $rights = array_map(static fn(mixed $key): string => (string) $key, $connection->fetchFirstColumn('SELECT right_key FROM core__role_right'));
        sort($names);
        sort($rights);

        return [$names, $rights];
    }

    private static function reload(int $id): Role
    {
        $entityManager = self::entityManager();
        $entityManager->clear();
        $role = $entityManager->find(Role::class, $id);
        self::assertInstanceOf(Role::class, $role);

        return $role;
    }

    private static function service(): RoleService
    {
        $service = self::getContainer()->get(RoleService::class);
        self::assertInstanceOf(RoleService::class, $service);

        return $service;
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
