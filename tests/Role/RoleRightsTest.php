<?php

namespace Vereinshafen\Core\Tests\Role;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RoleRightsTest extends KernelTestCase
{
    private const string MANAGE = 'core.roles.manage';
    private const string MEMBER = 'member:7';

    /**
     * @return iterable<string, array{'create'|'update'|'delete'|'createIfAbsent'|'grant'|'revoke', 'without'|'with'|'system', bool}> method, who acts, served
     */
    public static function cases(): iterable
    {
        foreach (['create', 'update', 'delete', 'createIfAbsent'] as $method) {
            yield "$method: an account without the right" => [$method, 'without', false];
            yield "$method: an account with the right" => [$method, 'with', true];
        }
        foreach (['grant', 'revoke'] as $method) {
            yield "$method: an account holding the right to manage roles" => [$method, 'with', false];
            yield "$method: the system" => [$method, 'system', true];
        }
    }

    /**
     * @param 'create'|'update'|'delete'|'createIfAbsent'|'grant'|'revoke' $method
     * @param 'without'|'with'|'system'                                    $actor
     */
    #[Test]
    #[DataProvider('cases')]
    public function SEC_23_Rights(string $method, string $actor, bool $served): void
    {
        $container = self::getContainer();
        $kasse = AccessFixture::role($container, 'Kasse', [TestRightProvider::READ]);
        $grant = $method === 'revoke' ? AccessFixture::grant($container, $kasse, self::MEMBER, null) : null;
        match ($actor) {
            'without' => ActsAs::account($container, 'member:1'),
            'with' => ActsAs::account($container, 'member:1', [self::MANAGE]),
            'system' => ActsAs::system($container),
        };
        $before = self::stored();

        $refused = null;
        try {
            match ($method) {
                'create' => self::service()->create('Jugendwart', [TestRightProvider::READ]),
                'update' => self::service()->update($kasse, 'Kassierer', [TestRightProvider::READ, TestRightProvider::MANAGE]),
                'delete' => self::service()->delete($kasse),
                'createIfAbsent' => self::service()->createIfAbsent('Jugendwart', [TestRightProvider::READ]),
                'grant' => self::service()->grant($kasse, self::MEMBER, null),
                'revoke' => self::service()->revoke($grant),
            };
        } catch (AccessDeniedException $caught) {
            $refused = $caught;
        }

        self::entityManager()->clear();
        $after = self::stored();
        if (!$served) {
            self::assertNotNull($refused, 'The call was not refused.');
            self::assertSame($before, $after, 'A refused call changed the roles or their grants.');

            return;
        }
        self::assertNull($refused, 'The call was refused.');
        [$names, , $grants] = $after;
        $kasseGrant = 'Kasse ' . self::MEMBER;
        match ($method) {
            'create', 'createIfAbsent' => self::assertContains('Jugendwart', $names, 'The role was not created.'),
            'update' => self::assertSame([true, false], [in_array('Kassierer', $names, true), in_array('Kasse', $names, true)], 'The role was not renamed.'),
            'delete' => self::assertNotContains('Kasse', $names, 'The role was not deleted.'),
            'grant' => self::assertContains($kasseGrant, $grants, 'The role was not granted.'),
            'revoke' => self::assertNotContains($kasseGrant, $grants, 'The grant was not revoked.'),
        };
    }

    /** @return array{list<string>, list<string>, list<string>} names of all roles, all stored role rights and all grants (role and key), sorted */
    private static function stored(): array
    {
        $connection = self::entityManager()->getConnection();
        $names = array_map(static fn(mixed $name): string => (string) $name, $connection->fetchFirstColumn('SELECT name FROM core__role'));
        $rights = array_map(static fn(mixed $key): string => (string) $key, $connection->fetchFirstColumn('SELECT right_key FROM core__role_right'));
        $grants = array_map(
            static fn(array $row): string => $row['name'] . ' ' . $row['principal_key'] . ($row['area_id'] === null ? '' : ' ' . $row['area_id']),
            $connection->fetchAllAssociative('SELECT r.name, g.principal_key, g.area_id FROM core__role_grant g JOIN core__role r ON r.id = g.role_id'),
        );
        sort($names);
        sort($rights);
        sort($grants);

        return [$names, $rights, $grants];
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
