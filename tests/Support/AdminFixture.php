<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Core\Security\Admin;

/**
 * The administrator of the tests: inserted through the entity and the entity
 * manager, logged in through the test client.
 */
final class AdminFixture
{
    public const string USERNAME = 'vorstand';
    public const string EMAIL = 'vorstand@example.org';
    public const string PASSWORD = 'ein-sehr-langes-Passwort';
    public const string FIREWALL = 'main';

    /** Inserts the administrator with the password PASSWORD. */
    public static function create(KernelBrowser $client): Admin
    {
        $container = $client->getContainer();

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);
        $hash = $hasher->hashPassword(new Admin(self::USERNAME, self::EMAIL, ''), self::PASSWORD);

        $admin = new Admin(self::USERNAME, self::EMAIL, $hash);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);
        $entityManager->persist($admin);
        $entityManager->flush();

        return $admin;
    }

    /** Inserts the administrator and logs the client in as it. */
    public static function logIn(KernelBrowser $client): Admin
    {
        $admin = self::create($client);
        $client->loginUser($admin, self::FIREWALL);

        return $admin;
    }

    /**
     * Starts a test in the state before the setup: the database is empty in
     * every test, but the application remembers an existing administrator in
     * its cache, which outlives the test's transaction.
     */
    public static function withoutAdmin(KernelBrowser $client): void
    {
        /** @var CacheItemPoolInterface $cache */
        $cache = $client->getContainer()->get('cache.app');
        $cache->clear();
    }
}
