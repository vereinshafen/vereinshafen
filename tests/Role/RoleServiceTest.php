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
