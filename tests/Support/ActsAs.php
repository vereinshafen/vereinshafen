<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Security\PrincipalInterface;

/**
 * Who acts in a kernel test that calls the services directly; pass the test
 * container (self::getContainer()). Each call replaces the one before:
 *
 * - an account or the administrator: its token in the token storage;
 * - nobody: a main request on the request stack and no token, as a page
 *   opened without login;
 * - the system: no token and no request, as on the command line.
 *
 * What a test prepares before the step under test it prepares with
 * bySystem(), which leaves who acts as it was.
 */
final class ActsAs
{
    /**
     * Acts as an account that holds these rights in each of the areas, without
     * an area everywhere; without rights it holds none. The role and its
     * grants are made by the system. Another call with the same key adds
     * other rights to it.
     *
     * @param non-empty-string $key
     * @param list<string>     $rights
     */
    public static function account(ContainerInterface $container, string $key, array $rights = [], Area ...$areas): TestPrincipal
    {
        if ($rights !== []) {
            self::bySystem($container, static function () use ($container, $key, $rights, $areas): void {
                $sorted = array_unique($rights);
                sort($sorted);
                $role = AccessFixture::role($container, $key . ' ' . substr(hash('sha256', implode(' ', $sorted)), 0, 8), $rights);
                foreach ($areas === [] ? [null] : $areas as $area) {
                    AccessFixture::grant($container, $role, $key, $area);
                }
            });
        }
        $principal = new TestPrincipal($key);
        self::principal($container, $principal);

        return $principal;
    }

    /**
     * Acts as an account that holds every right registered at this moment,
     * without an area: the core's and those of the switched-on modules.
     *
     * @param non-empty-string $key
     */
    public static function accountWithEveryRight(ContainerInterface $container, string $key): TestPrincipal
    {
        return self::account($container, $key, self::everyRight($container));
    }

    /**
     * The keys of every right registered at this moment.
     *
     * @return list<string>
     */
    public static function everyRight(ContainerInterface $container): array
    {
        $registry = self::get($container, RightRegistry::class);

        return array_map(static fn($right): string => $right->key, $registry->all());
    }

    /** Acts as the given account, e.g. a member loaded from the database. */
    public static function principal(ContainerInterface $container, PrincipalInterface&UserInterface $principal): void
    {
        self::get($container, TokenStorageInterface::class, 'security.token_storage')
            ->setToken(new UsernamePasswordToken($principal, AdminFixture::FIREWALL, $principal->getRoles()));
    }

    /**
     * Acts as the administrator, stored with AdminFixture::EMAIL and
     * AdminFixture::PASSWORD unless it is stored already.
     */
    public static function administrator(ContainerInterface $container): Admin
    {
        $entityManager = self::get($container, EntityManagerInterface::class);
        $admin = $entityManager->getRepository(Admin::class)->findOneBy(['email' => AdminFixture::EMAIL]);
        if (!$admin instanceof Admin) {
            $hasher = self::get($container, UserPasswordHasherInterface::class);
            $admin = new Admin(AdminFixture::EMAIL, $hasher->hashPassword(new Admin(AdminFixture::EMAIL, ''), AdminFixture::PASSWORD));
            $entityManager->persist($admin);
            $entityManager->flush();
        }
        self::principal($container, $admin);

        return $admin;
    }

    /** Acts as nobody: a main request without login. */
    public static function nobody(ContainerInterface $container): void
    {
        self::tokens($container)->setToken(null);
        $requests = self::requests($container);
        if ($requests->getMainRequest() === null) {
            $requests->push(Request::create('/'));
        }
    }

    /** Acts as the system: no token and no request, the rule of the command line. */
    public static function system(ContainerInterface $container): void
    {
        self::tokens($container)->setToken(null);
        $requests = self::requests($container);
        while ($requests->pop() !== null) {
        }
    }

    /**
     * Runs the preparation of a test as the system, in the system scope the
     * entry points open; who acts afterwards is who acted before.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public static function bySystem(ContainerInterface $container, callable $work): mixed
    {
        return self::get($container, SystemScope::class, 'vereinshafen.system_scope')->run($work);
    }

    private static function tokens(ContainerInterface $container): TokenStorageInterface
    {
        return self::get($container, TokenStorageInterface::class, 'security.token_storage');
    }

    private static function requests(ContainerInterface $container): RequestStack
    {
        return self::get($container, RequestStack::class, 'request_stack');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function get(ContainerInterface $container, string $class, ?string $id = null): object
    {
        $service = $container->get($id ?? $class);
        assert($service instanceof $class);

        return $service;
    }
}
