<?php

namespace Vereinshafen\Core\Tests\Role;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Role\GrantOption;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Role\RoleGrantRefusedException;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RoleGrantingTest extends KernelTestCase
{
    private const string MEMBER = 'member:7';

    #[Test]
    public function ROLE_06_GrantsAndRevokes(): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $admin = self::admin();
        // TestRightProvider::READ knows areas, MANAGE does not.
        $vorstand = AccessFixture::role($container, 'Vorstand', [TestRightProvider::MANAGE]);
        $team = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $sommerfest = AccessFixture::area($container, 'Sommerfest');
        $other = AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]);
        AccessFixture::grant($container, $other, 'member:8', null);

        $everywhere = $granting->grant($admin, self::MEMBER, self::id($vorstand), null);
        $forArea = $granting->grant($admin, self::MEMBER, self::id($team), self::id($sommerfest));
        $granting->grant($admin, self::MEMBER, self::id($team), null);
        self::assertSame(self::MEMBER, $everywhere->getPrincipalKey());
        self::assertNull($everywhere->getArea());
        self::assertSame('Sommerfest', $forArea->getArea()?->getName());

        self::entityManager()->clear();
        self::assertSame(
            [['Festteam', null], ['Festteam', 'Sommerfest'], ['Vorstand', null]],
            self::described($granting->grantsOf(self::MEMBER)),
            'The grants are not listed by role name, then area with "everywhere" first.'
        );

        $forAreaId = $forArea->getId();
        self::assertNotNull($forAreaId);
        $granting->revoke($admin, $forAreaId);
        self::entityManager()->clear();
        self::assertSame([['Festteam', null], ['Vorstand', null]], self::described($granting->grantsOf(self::MEMBER)));

        self::assertSame([['Kasse', null]], self::described($granting->grantsOf('member:8')), 'The grants of another key changed.');
    }

    /**
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function areaCases(): iterable
    {
        // role (area-scoped or plain), area (none, active, archived), granted before, accepted
        yield 'area role without area = everywhere' => ['area', 'none', false, true];
        yield 'area role with area' => ['area', 'active', false, true];
        yield 'plain role with area refused' => ['plain', 'active', false, false];
        yield 'duplicate grant refused' => ['area', 'active', true, false];
        yield 'archived area refused' => ['area', 'archived', false, false];
    }

    #[Test]
    #[DataProvider('areaCases')]
    public function ROLE_06_AreaOnlyWhenNeeded(string $roleKind, string $areaKind, bool $grantedBefore, bool $accepted): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $admin = self::admin();
        $role = $roleKind === 'area'
            ? AccessFixture::role($container, 'Festteam', [TestRightProvider::READ, TestRightProvider::MANAGE])
            : AccessFixture::role($container, 'Vorstand', [TestRightProvider::MANAGE]);
        $area = null;
        if ($areaKind !== 'none') {
            $area = AccessFixture::area($container, 'Sommerfest');
            if ($areaKind === 'archived') {
                self::areaService()->archive($area);
            }
        }
        $areaId = $area === null ? null : self::id($area);

        $option = self::optionFor($granting->grantable($admin), $role);
        self::assertSame($roleKind === 'area', $option->needsArea, 'The role is not offered with the right need for an area.');

        if ($grantedBefore) {
            $granting->grant($admin, self::MEMBER, self::id($role), $areaId);
        }
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        $refused = null;
        try {
            $granting->grant($admin, self::MEMBER, self::id($role), $areaId);
        } catch (RoleGrantRefusedException $caught) {
            $refused = $caught;
        }

        self::entityManager()->clear();
        $after = self::described($granting->grantsOf(self::MEMBER));
        if (!$accepted) {
            self::assertNotNull($refused, 'The grant was accepted.');
            self::assertSame($before, $after, 'A refused grant changed the grants.');

            return;
        }
        self::assertNull($refused, 'The grant was refused: ' . $refused?->getMessage());
        self::assertSame([[$role->getName(), $area?->getName()]], $after);
    }

    /** @param list<GrantOption> $options */
    private static function optionFor(array $options, Role $role): GrantOption
    {
        foreach ($options as $option) {
            if ($option->role->getId() === $role->getId()) {
                return $option;
            }
        }
        self::fail('The administrator is not offered the role ' . $role->getName() . '.');
    }

    /**
     * @param list<RoleGrant> $grants
     *
     * @return list<array{string, string|null}>
     */
    private static function described(array $grants): array
    {
        return array_map(
            static fn(RoleGrant $grant): array => [$grant->getRole()->getName(), $grant->getArea()?->getName()],
            $grants
        );
    }

    private static function id(Role|Area $entity): int
    {
        $id = $entity->getId();
        self::assertNotNull($id);

        return $id;
    }

    private static function admin(): Admin
    {
        return new Admin(AdminFixture::USERNAME, AdminFixture::EMAIL, '');
    }

    private static function granting(): RoleGranting
    {
        $granting = self::getContainer()->get(RoleGranting::class);
        self::assertInstanceOf(RoleGranting::class, $granting);

        return $granting;
    }

    private static function areaService(): AreaService
    {
        $service = self::getContainer()->get(AreaService::class);
        self::assertInstanceOf(AreaService::class, $service);

        return $service;
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
