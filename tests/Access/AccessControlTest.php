<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class AccessControlTest extends KernelTestCase
{
    #[Test]
    public function ROLE_04_GrantsHoldEverywhereOrInOneArea(): void
    {
        $container = self::getContainer();
        $access = self::accessControl();
        $a = AccessFixture::area($container, 'Jugend');
        $b = AccessFixture::area($container, 'Senioren');
        $reader = AccessFixture::role($container, 'Leser', [TestRightProvider::READ]);
        $manager = AccessFixture::role($container, 'Verwalter', [TestRightProvider::READ, TestRightProvider::MANAGE]);

        // Granted without area: everywhere.
        $everywhere = new TestPrincipal('member:1');
        AccessFixture::grant($container, $reader, $everywhere->key(), null);
        self::assertTrue($access->allows($everywhere, TestRightProvider::READ, self::id($a)));
        self::assertTrue($access->allows($everywhere, TestRightProvider::READ, self::id($b)));
        self::assertTrue($access->allows($everywhere, TestRightProvider::READ, null));
        self::assertTrue($access->areasFor($everywhere, TestRightProvider::READ)->isAll());

        // Granted for area A: there only.
        $member = new TestPrincipal('member:2');
        $grantA = AccessFixture::grant($container, $reader, $member->key(), $a);
        self::assertTrue($access->allows($member, TestRightProvider::READ, self::id($a)));
        self::assertFalse($access->allows($member, TestRightProvider::READ, self::id($b)));
        $areas = $access->areasFor($member, TestRightProvider::READ);
        self::assertFalse($areas->isAll());
        self::assertSame([self::id($a)], $areas->ids());
        self::assertTrue($areas->contains(self::id($a)));
        self::assertFalse($areas->contains(self::id($b)));

        // A second role for area B adds up with the first.
        AccessFixture::grant($container, $manager, $member->key(), $b);
        self::assertTrue($access->allows($member, TestRightProvider::READ, self::id($a)));
        self::assertTrue($access->allows($member, TestRightProvider::READ, self::id($b)));
        self::assertTrue($access->allows($member, TestRightProvider::MANAGE, self::id($b)));
        $ids = $access->areasFor($member, TestRightProvider::READ)->ids();
        sort($ids);
        $expected = [self::id($a), self::id($b)];
        sort($expected);
        self::assertSame($expected, $ids);
        self::assertSame(['Leser', 'Verwalter'], self::names($access->rolesOf($member)));

        // The same grant again returns the first one.
        $again = AccessFixture::grant($container, $reader, $member->key(), $a);
        self::assertSame($grantA->getId(), $again->getId());
        self::assertSame(['Leser', 'Verwalter'], self::names($access->rolesOf($member)));

        // After revoking the grant for A the right is gone there.
        $roleService = $container->get(RoleService::class);
        self::assertInstanceOf(RoleService::class, $roleService);
        $roleService->revoke($grantA);
        self::assertFalse($access->allows($member, TestRightProvider::READ, self::id($a)));
        self::assertTrue($access->allows($member, TestRightProvider::READ, self::id($b)));
        self::assertSame(['Verwalter'], self::names($access->rolesOf($member)));
    }

    /**
     * Grants are pairs of the role's right keys and the area ('A', 'B' or null
     * for everywhere); the check asks for one right in area 'A', 'B' or null.
     *
     * @return iterable<string, array{list<array{list<string>, string|null}>, bool, string, string|null, bool}>
     */
    public static function checks(): iterable
    {
        yield 'refused: no grant' => [[], false, TestRightProvider::READ, 'A', false];
        yield 'refused: grant only for another area' => [[[[TestRightProvider::READ], 'B']], false, TestRightProvider::READ, 'A', false];
        yield 'refused: role without that right' => [[[[TestRightProvider::MANAGE], null]], false, TestRightProvider::READ, 'A', false];
        yield 'refused: right not registered' => [[[['gone.read'], null]], false, 'gone.read', 'A', false];
        yield 'refused: right not registered, administrator' => [[], true, 'gone.read', 'A', false];
        yield 'refused: no area and no grant' => [[], false, TestRightProvider::READ, null, false];
        yield 'allowed: administrator, registered right in any area' => [[], true, TestRightProvider::READ, 'B', true];
        yield 'allowed: not area-scoped right through a grant for another area' => [[[[TestRightProvider::MANAGE], 'B']], false, TestRightProvider::MANAGE, 'A', true];
    }

    /**
     * @param list<array{list<string>, string|null}> $grants
     */
    #[Test]
    #[DataProvider('checks')]
    public function ROLE_05_RefusedWithoutRightForTheArea(array $grants, bool $administrator, string $right, ?string $area, bool $allowed): void
    {
        $container = self::getContainer();
        $areas = ['A' => AccessFixture::area($container, 'Jugend'), 'B' => AccessFixture::area($container, 'Senioren')];
        $member = new TestPrincipal('member:1');
        foreach ($grants as $index => [$rightKeys, $grantArea]) {
            $role = AccessFixture::role($container, 'Rolle ' . $index, $rightKeys);
            AccessFixture::grant($container, $role, $member->key(), $grantArea === null ? null : $areas[$grantArea]);
        }
        $principal = $administrator ? new Admin(AdminFixture::USERNAME, AdminFixture::EMAIL, '') : $member;

        self::assertSame(
            $allowed,
            self::accessControl()->allows($principal, $right, $area === null ? null : self::id($areas[$area])),
        );
    }

    private static function accessControl(): AccessControl
    {
        $access = self::getContainer()->get(AccessControl::class);
        self::assertInstanceOf(AccessControl::class, $access);

        return $access;
    }

    private static function id(Area $area): int
    {
        $id = $area->getId();
        self::assertNotNull($id);

        return $id;
    }

    /**
     * @param list<Role> $roles
     *
     * @return list<string>
     */
    private static function names(array $roles): array
    {
        return array_map(static fn(Role $role): string => $role->getName(), $roles);
    }
}
