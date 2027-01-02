<?php

namespace Vereinshafen\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Entity\RoleGrant;
use Vereinshafen\User\Entity\User;

/**
 * For WebTestCase, together with ModulesDirectory: clients on a database with the migrations run and no other
 * user than those the test creates. Every client sends the origin of the page, as a browser does with a form.
 */
trait LoggedIn
{
    /** The password of the users the clients are logged in as. */
    protected const string PASSWORD = 'passwort-des-tests';

    /**
     * A client that is logged out. The options are those of createClient().
     *
     * @param array{environment?: string, debug?: bool} $options
     */
    protected static function clientWithoutUser(array $options = []): KernelBrowser
    {
        $client = self::createClient($options);
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $client->request('GET', '/login');
        $connection = self::getContainer()->get(Connection::class);
        $connection->createQueryBuilder()->delete('app_user')->executeStatement();
        $connection->createQueryBuilder()->delete('role')->executeStatement();

        return $client;
    }

    /**
     * A client logged in as the administrator admin@example.org.
     */
    protected static function administratorClient(): KernelBrowser
    {
        $client = self::clientWithoutUser();
        $client->loginUser(self::createUser('admin@example.org', true, self::PASSWORD));

        return $client;
    }

    /**
     * A client logged in as user@example.org, who is no administrator and so holds no right.
     */
    protected static function userClient(): KernelBrowser
    {
        $client = self::clientWithoutUser();
        $client->loginUser(self::createUser('user@example.org', false, self::PASSWORD));

        return $client;
    }

    protected static function createUser(string $email, bool $administrator, string $password): User
    {
        $user = new User($email, $administrator);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, $password));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    /**
     * Stores a role with these rights and grants it to each of the holders.
     *
     * @param list<string> $rights names of rights
     */
    protected static function createRole(string $name, array $rights, User ...$holders): Role
    {
        $role = new Role($name);
        $role->setRights($rights);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($role);
        foreach ($holders as $holder) {
            // The holder may come from an earlier request, whose entity manager is gone.
            $user = $entityManager->getReference(User::class, $holder->getId());
            assert($user !== null);
            $entityManager->persist(new RoleGrant($user, $role));
        }
        $entityManager->flush();

        return $role;
    }
}
