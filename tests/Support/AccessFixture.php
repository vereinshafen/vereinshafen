<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleService;

/**
 * Areas, roles and grants of the tests, created through the services of the
 * application by the system, whoever acts in the test; pass the test container
 * (self::getContainer()).
 */
final class AccessFixture
{
    public static function area(ContainerInterface $container, string $name): Area
    {
        return ActsAs::bySystem($container, static fn(): Area => self::get($container, AreaService::class)->create($name));
    }

    /**
     * Creates a role with the given rights. Keys that are not registered (a
     * switched-off module) are stored directly in the table, as they would
     * remain from before.
     *
     * @param list<string> $rightKeys
     */
    public static function role(ContainerInterface $container, string $name, array $rightKeys): Role
    {
        $registry = self::get($container, RightRegistry::class);
        $registered = array_values(array_filter($rightKeys, $registry->has(...)));
        $role = ActsAs::bySystem($container, static fn(): Role => self::get($container, RoleService::class)->create($name, $registered));

        $connection = self::get($container, EntityManagerInterface::class)->getConnection();
        foreach (array_diff($rightKeys, $registered) as $key) {
            $connection->insert('core__role_right', ['role_id' => $role->getId(), 'right_key' => $key]);
        }

        return $role;
    }

    public static function grant(ContainerInterface $container, Role $role, string $principalKey, ?Area $area): RoleGrant
    {
        return ActsAs::bySystem($container, static fn(): RoleGrant => self::get($container, RoleService::class)->grant($role, $principalKey, $area));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function get(ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        assert($service instanceof $id);

        return $service;
    }
}
