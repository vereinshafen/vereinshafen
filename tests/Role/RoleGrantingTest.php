<?php

namespace Vereinshafen\Core\Tests\Role;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Role\GrantOption;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Role\RoleGrantRefusedException;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RoleGrantingTest extends KernelTestCase
{
    private const string MEMBER = 'member:7';
    private const string GRANT = 'core.roles.grant';

    #[Test]
    public function ROLE_06_GrantsAndRevokes(): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        // TestRightProvider::READ knows areas, MANAGE does not.
        $vorstand = AccessFixture::role($container, 'Vorstand', [TestRightProvider::MANAGE]);
        $team = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $sommerfest = AccessFixture::area($container, 'Sommerfest');
        $other = AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]);
        AccessFixture::grant($container, $other, 'member:8', null);

        ActsAs::administrator($container);
        $everywhere = $granting->grant(self::MEMBER, self::id($vorstand), null);
        $forArea = $granting->grant(self::MEMBER, self::id($team), self::id($sommerfest));
        $granting->grant(self::MEMBER, self::id($team), null);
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
        $granting->revoke($forAreaId);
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

        $option = self::optionFor($granting->grantable(ActsAs::administrator($container)), $role);
        self::assertSame($roleKind === 'area', $option->needsArea, 'The role is not offered with the right need for an area.');

        if ($grantedBefore) {
            ActsAs::administrator($container);
            $granting->grant(self::MEMBER, self::id($role), $areaId);
        }
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        $refused = null;
        try {
            ActsAs::administrator($container);
            $granting->grant(self::MEMBER, self::id($role), $areaId);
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

    /**
     * @return iterable<string, array{list<array{bool, list<string>}>, list<string>, string, string, bool}>
     */
    public static function selectionCases(): iterable
    {
        // the actor's granting roles (all roles, named roles), the roles offered, action, target role, accepted
        yield 'selected role is granted' => [[[false, ['Kasse']]], ['Kasse'], 'grant', 'Kasse', true];
        yield 'unselected role is refused' => [[[false, ['Kasse']]], ['Kasse'], 'grant', 'Festteam', false];
        yield 'revoking an unselected role is refused' => [[[false, ['Kasse']]], ['Kasse'], 'revoke', 'Festteam', false];
        yield 'all roles cover a later role' => [[[true, []]], ['Festteam', 'Kasse', 'Neu', 'Vergabe 1'], 'grant', 'Neu', true];
        yield 'two granting roles give the union' => [[[false, ['Kasse']], [false, ['Festteam']]], ['Festteam', 'Kasse'], 'grant', 'Festteam', true];
        yield 'without the right no options' => [[], [], 'grant', 'Kasse', false];
    }

    /**
     * @param list<array{bool, list<string>}> $granters
     * @param list<string>                    $offered
     */
    #[Test]
    #[DataProvider('selectionCases')]
    public function ROLE_07_GrantsOnlyNamedRoles(array $granters, array $offered, string $action, string $target, bool $accepted): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $roles = [
            'Kasse' => AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]),
            'Festteam' => AccessFixture::role($container, 'Festteam', [TestRightProvider::MANAGE]),
        ];
        $actor = new TestPrincipal('member:1');
        foreach ($granters as $number => [$all, $names]) {
            $ids = array_map(static fn(string $name): int => self::id($roles[$name]), $names);
            $granter = self::roleService()->create('Vergabe ' . ($number + 1), [self::GRANT], $all, $ids);
            AccessFixture::grant($container, $granter, $actor->key(), null);
        }
        if ($granters === []) {
            AccessFixture::grant($container, AccessFixture::role($container, 'Leser', [TestRightProvider::MANAGE]), $actor->key(), null);
        }
        // Created after the granting roles.
        $roles['Neu'] = AccessFixture::role($container, 'Neu', [TestRightProvider::MANAGE]);
        self::entityManager()->clear();

        self::assertSame(
            $offered,
            array_map(static fn(GrantOption $option): string => $option->role->getName(), $granting->grantable($actor)),
            'The actor is not offered exactly the named roles.'
        );

        $existing = null;
        if ($action === 'revoke') {
            $existing = ActsAs::bySystem($container, static fn() => $granting->grant(self::MEMBER, self::id($roles[$target]), null));
        }
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        $refused = null;
        try {
            if ($existing !== null) {
                ActsAs::principal($container, $actor);
                $granting->revoke((int) $existing->getId());
            } else {
                ActsAs::principal($container, $actor);
                $granting->grant(self::MEMBER, self::id($roles[$target]), null);
            }
        } catch (RoleGrantRefusedException $caught) {
            $refused = $caught;
        }

        self::entityManager()->clear();
        $after = self::described($granting->grantsOf(self::MEMBER));
        if (!$accepted) {
            self::assertNotNull($refused, 'The ' . $action . ' was accepted.');
            self::assertSame($before, $after, 'A refused ' . $action . ' changed the grants.');

            return;
        }
        self::assertNull($refused, 'The ' . $action . ' was refused: ' . $refused?->getMessage());
        self::assertSame([[$target, null]], $after);
    }

    /**
     * @return iterable<string, array{string|null, string, string, string|null, bool}>
     */
    public static function areaLimitCases(): iterable
    {
        // area of the actor's granting role (null = everywhere), action, role (with or without area right), area of the grant, accepted
        yield 'area role in the own area is granted' => ['Nord', 'grant', 'area', 'Nord', true];
        yield 'area role in another area is refused' => ['Nord', 'grant', 'area', 'Süd', false];
        yield 'area role everywhere is refused' => ['Nord', 'grant', 'area', null, false];
        yield 'role without area rights is refused' => ['Nord', 'grant', 'plain', null, false];
        yield 'grant in the own area is revoked' => ['Nord', 'revoke', 'area', 'Nord', true];
        yield 'grant in another area is not revoked' => ['Nord', 'revoke', 'area', 'Süd', false];
        yield 'grant everywhere is not revoked' => ['Nord', 'revoke', 'area', null, false];
        yield 'holder everywhere grants for an area' => [null, 'grant', 'area', 'Süd', true];
        yield 'holder everywhere grants everywhere' => [null, 'grant', 'area', null, true];
    }

    #[Test]
    #[DataProvider('areaLimitCases')]
    public function ROLE_07_AreaLimitedGranting(?string $holderArea, string $action, string $roleKind, ?string $grantArea, bool $accepted): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $areas = ['Nord' => AccessFixture::area($container, 'Nord'), 'Süd' => AccessFixture::area($container, 'Süd')];
        // TestRightProvider::READ knows areas, MANAGE does not.
        $role = $roleKind === 'area'
            ? AccessFixture::role($container, 'Festteam', [TestRightProvider::READ])
            : AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]);
        $actor = new TestPrincipal('member:1');
        $granter = self::roleService()->create('Bereichsleitung', [self::GRANT], true);
        AccessFixture::grant($container, $granter, $actor->key(), $holderArea === null ? null : $areas[$holderArea]);
        $areaId = $grantArea === null ? null : self::id($areas[$grantArea]);

        $existing = null;
        if ($action === 'revoke') {
            $existing = ActsAs::bySystem($container, static fn() => $granting->grant(self::MEMBER, self::id($role), $areaId));
        }
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        $refused = null;
        try {
            if ($existing !== null) {
                $stored = self::entityManager()->find(RoleGrant::class, $existing->getId());
                self::assertInstanceOf(RoleGrant::class, $stored);
                self::assertSame($accepted, $granting->mayRevoke($actor, $stored), 'mayRevoke() does not match the case.');
                ActsAs::principal($container, $actor);
                $granting->revoke((int) $existing->getId());
            } else {
                ActsAs::principal($container, $actor);
                $granting->grant(self::MEMBER, self::id($role), $areaId);
            }
        } catch (RoleGrantRefusedException $caught) {
            $refused = $caught;
        }

        self::entityManager()->clear();
        $after = self::described($granting->grantsOf(self::MEMBER));
        if (!$accepted) {
            self::assertNotNull($refused, 'The ' . $action . ' was accepted.');
            self::assertSame($before, $after, 'A refused ' . $action . ' changed the grants.');

            return;
        }
        self::assertNull($refused, 'The ' . $action . ' was refused: ' . $refused?->getMessage());
        self::assertSame($action === 'revoke' ? [] : [[$role->getName(), $grantArea]], $after);
    }

    #[Test]
    public function SEC_02_AreaGranterIsNotOfferedMixedRoles(): void
    {
        $container = self::getContainer();
        // TestRightProvider::READ knows areas, MANAGE does not.
        $areaRole = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $mixedRole = AccessFixture::role($container, 'Abteilungskasse', [TestRightProvider::READ, TestRightProvider::MANAGE]);
        $actor = new TestPrincipal('member:1');
        $granter = self::roleService()->create('Bereichsleitung', [self::GRANT], false, [self::id($areaRole), self::id($mixedRole)]);
        AccessFixture::grant($container, $granter, $actor->key(), AccessFixture::area($container, 'Nord'));
        self::entityManager()->clear();

        self::assertSame(
            ['Festteam'],
            array_map(static fn(GrantOption $option): string => $option->role->getName(), self::granting()->grantable($actor)),
            'The granter limited to one area is not offered exactly the role with area rights only.'
        );
    }

    #[Test]
    public function SEC_08_GrantAndRevokeStayInTheArea(): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $north = AccessFixture::area($container, 'Nord');
        $south = AccessFixture::area($container, 'Süd');
        // TestRightProvider::READ knows areas.
        $team = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $actor = new TestPrincipal('member:1');
        $granter = self::roleService()->create('Bereichsleitung', [self::GRANT], true);
        AccessFixture::grant($container, $granter, $actor->key(), $north);
        // The granter holds a right in the other area too, only not the one to grant.
        AccessFixture::grant($container, $team, $actor->key(), $south);
        $existing = ActsAs::bySystem($container, static fn() => $granting->grant(self::MEMBER, self::id($team), self::id($south)));
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        foreach (['Festteam' => $team, 'Bereichsleitung' => $granter] as $name => $role) {
            $refused = null;
            try {
                ActsAs::principal($container, $actor);
                $granting->grant(self::MEMBER, self::id($role), self::id($south));
            } catch (RoleGrantRefusedException $caught) {
                $refused = $caught;
            }
            self::assertNotNull($refused, sprintf('The role %s was granted for another area.', $name));
        }

        $stored = self::entityManager()->find(RoleGrant::class, $existing->getId());
        self::assertInstanceOf(RoleGrant::class, $stored);
        self::assertFalse($granting->mayRevoke($actor, $stored), 'A grant of another area is offered for revoking.');
        $refused = null;
        try {
            ActsAs::principal($container, $actor);
            $granting->revoke((int) $existing->getId());
        } catch (RoleGrantRefusedException $caught) {
            $refused = $caught;
        }
        self::assertNotNull($refused, 'A grant of another area was revoked.');

        self::entityManager()->clear();
        self::assertSame($before, self::described($granting->grantsOf(self::MEMBER)), 'The grants of another area changed.');
    }

    /**
     * @return iterable<string, array{'grant'|'grantAny'|'revoke'|'forget', 'without'|'granter'|'nobody'|'administrator'|'system', 'Nord'|'Süd'|null, class-string<Throwable>|null}>
     *                                                                                                                                                                                action, who acts, area of the grant, the refusal (null: served)
     */
    public static function actorCases(): iterable
    {
        yield 'grant by an account without the right to grant' => ['grant', 'without', 'Nord', RoleGrantRefusedException::class];
        yield 'revoke by an account without the right to grant' => ['revoke', 'without', 'Nord', RoleGrantRefusedException::class];
        yield 'grant by the granter of area A in A' => ['grant', 'granter', 'Nord', null];
        yield 'grant by the granter of area A in B' => ['grant', 'granter', 'Süd', RoleGrantRefusedException::class];
        yield 'revoke by the granter of area A in A' => ['revoke', 'granter', 'Nord', null];
        yield 'revoke by the granter of area A in B' => ['revoke', 'granter', 'Süd', RoleGrantRefusedException::class];
        yield 'grant by nobody' => ['grant', 'nobody', 'Nord', AccessDeniedException::class];
        yield 'revoke by nobody' => ['revoke', 'nobody', 'Nord', AccessDeniedException::class];
        yield 'the system grants any role' => ['grantAny', 'system', null, null];
        yield 'forget by the administrator' => ['forget', 'administrator', 'Nord', AccessDeniedException::class];
        yield 'forget by the system' => ['forget', 'system', 'Nord', null];
    }

    /**
     * @param 'grant'|'grantAny'|'revoke'|'forget'                  $action
     * @param 'without'|'granter'|'nobody'|'administrator'|'system' $actor
     * @param 'Nord'|'Süd'|null                                     $areaName
     * @param class-string<Throwable>|null                          $refusal
     */
    #[Test]
    #[DataProvider('actorCases')]
    public function SEC_23_ActsAsActor(string $action, string $actor, ?string $areaName, ?string $refusal): void
    {
        $container = self::getContainer();
        $granting = self::granting();
        $areas = ['Nord' => AccessFixture::area($container, 'Nord'), 'Süd' => AccessFixture::area($container, 'Süd')];
        // TestRightProvider::READ knows areas.
        $team = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $vorstand = AccessFixture::role($container, 'Vorstand', ['core.roles.manage']);
        $granter = ActsAs::bySystem($container, static fn(): Role => self::roleService()->create('Bereichsleitung', [self::GRANT], true));
        AccessFixture::grant($container, $granter, 'member:1', $areas['Nord']);
        $area = $areaName === null ? null : $areas[$areaName];
        $existing = in_array($action, ['revoke', 'forget'], true) ? AccessFixture::grant($container, $team, self::MEMBER, $area) : null;
        match ($actor) {
            'without' => ActsAs::account($container, 'member:2'),
            'granter' => ActsAs::principal($container, new TestPrincipal('member:1')),
            'nobody' => ActsAs::nobody($container),
            'administrator' => ActsAs::administrator($container),
            'system' => ActsAs::system($container),
        };
        self::entityManager()->clear();
        $before = self::described($granting->grantsOf(self::MEMBER));

        $thrown = null;
        try {
            match ($action) {
                'grant' => $granting->grant(self::MEMBER, self::id($team), $area === null ? null : self::id($area)),
                'grantAny' => $granting->grant(self::MEMBER, self::id($vorstand), null),
                'revoke' => $granting->revoke((int) $existing->getId()),
                'forget' => $granting->forget(self::MEMBER),
            };
        } catch (RoleGrantRefusedException|AccessDeniedException $caught) {
            $thrown = $caught;
        }

        self::entityManager()->clear();
        $after = self::described($granting->grantsOf(self::MEMBER));
        if ($refusal !== null) {
            self::assertInstanceOf($refusal, $thrown, 'The call was served or refused otherwise.');
            self::assertSame($before, $after, 'A refused call changed the grants.');

            return;
        }
        self::assertNull($thrown, 'The call was refused.');
        match ($action) {
            'grant' => self::assertContains(['Festteam', $areaName], $after, 'The role was not granted.'),
            'grantAny' => self::assertContains(['Vorstand', null], $after, 'The system could not grant the role.'),
            'revoke', 'forget' => self::assertSame([], $after, 'The grant is still there.'),
        };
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

    private static function granting(): RoleGranting
    {
        $granting = self::getContainer()->get(RoleGranting::class);
        self::assertInstanceOf(RoleGranting::class, $granting);

        return $granting;
    }

    private static function roleService(): RoleService
    {
        $service = self::getContainer()->get(RoleService::class);
        self::assertInstanceOf(RoleService::class, $service);

        return $service;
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
