<?php

namespace Vereinshafen\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('app_user')->executeStatement();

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
}
