<?php

namespace Vereinshafen\Tests\User;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class SessionTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testSEC_03_SessionEndsAfterTwoHours(): void
    {
        $client = self::administratorClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::ageSession($client, 7190);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::ageSession($client, 7201);
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testIAM_03_LockEndsOpenSession(): void
    {
        $client = self::userClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        // Another client locks the user: the change reaches the database only.
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(User::class)->findOneBy(['email' => 'user@example.org'])?->setLocked(true);
        $entityManager->flush();
        $client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    /**
     * Moves the last use of the session of the client back by the seconds given.
     */
    private static function ageSession(KernelBrowser $client, int $seconds): void
    {
        $sessionId = $client->getCookieJar()->get('PHPSESSID')?->getValue();
        self::assertNotNull($sessionId, 'The client holds no session.');
        // A connection of its own, outside the transaction of the test: the session handler uses one of its own too.
        $connection = DriverManager::getConnection(self::getContainer()->get(Connection::class)->getParams());
        $changed = $connection->executeStatement(
            'UPDATE sessions SET sess_time = sess_time - :seconds, sess_lifetime = sess_lifetime - :seconds'
            . ' WHERE sess_id = :id',
            ['seconds' => $seconds, 'id' => $sessionId]
        );
        $connection->close();
        self::assertSame(1, $changed, 'The session is not stored in the database.');
    }
}
