<?php

namespace Vereinshafen\Core\Tests\Install;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\EnvVarProcessor;
use Vereinshafen\Core\Install\DatabaseAccess;
use Vereinshafen\Core\Install\DatabaseAccessException;
use Vereinshafen\Core\Install\UnsupportedDatabaseException;

final class DatabaseAccessTest extends KernelTestCase
{
    private const string AWKWARD = 'a@b:c/d%e+f&g#h?i';

    /** @return iterable<string, array{'mariadb'|'postgresql', string, string}> driver, reported version, short version */
    public static function servers(): iterable
    {
        yield 'MariaDB 11.8.10-MariaDB-ubu2404' => ['mariadb', '11.8.10-MariaDB-ubu2404', '11.8.10-MariaDB'];
        yield 'MariaDB 5.5.5-11.8.10-MariaDB' => ['mariadb', '5.5.5-11.8.10-MariaDB', '11.8.10-MariaDB'];
        yield 'PostgreSQL 19.0 (Debian 19.0-2.pgdg13+1)' => ['postgresql', '19.0 (Debian 19.0-2.pgdg13+1)', '19.0'];
    }

    /** @param 'mariadb'|'postgresql' $driver */
    #[Test]
    #[DataProvider('servers')]
    public function HOST_01_DatabaseUrl(string $driver, string $reported, string $short): void
    {
        $access = new DatabaseAccess($driver, 'db.example', null, 'verein_' . self::AWKWARD, 'user_' . self::AWKWARD, 'pass_' . self::AWKWARD);
        $url = $access->url(DatabaseAccess::serverVersion($reported, $driver));

        // What Symfony does with the value of .env.local.php: %env(resolve:DATABASE_URL)%, then DoctrineBundle's DSN parser.
        $resolved = (new EnvVarProcessor(new Container()))->getEnv('resolve', 'DATABASE_URL', static fn(): string => $url);
        self::assertIsString($resolved);
        $params = (new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']))->parse($resolved);

        self::assertSame('user_' . self::AWKWARD, $params['user'] ?? null);
        self::assertSame('pass_' . self::AWKWARD, $params['password'] ?? null);
        self::assertSame('verein_' . self::AWKWARD, $params['dbname'] ?? null);
        self::assertSame($short, $params['serverVersion'] ?? null);
    }

    /** @return iterable<string, array{string, string}> reported version, the version named in the refusal */
    public static function unsupportedServers(): iterable
    {
        yield 'MySQL 8.4.3' => ['8.4.3', '8.4.3'];
        yield 'MariaDB 11.4.5' => ['11.4.5-MariaDB', '11.4.5'];
    }

    #[Test]
    #[DataProvider('unsupportedServers')]
    public function HOST_01_UnsupportedServer(string $reported, string $named): void
    {
        try {
            DatabaseAccess::serverVersion($reported, 'mariadb');
            self::fail(sprintf('The server %s was accepted.', $reported));
        } catch (UnsupportedDatabaseException $refusal) {
            self::assertStringContainsString($named, $refusal->getMessage());
        }
    }

    #[Test]
    public function HOST_01_FailureHidesPassword(): void
    {
        $password = 'Wrong-' . bin2hex(random_bytes(6)) . '-' . self::AWKWARD;
        $access = self::testDatabase($password);

        try {
            $access->probe();
            self::fail('The connection with a wrong password succeeded.');
        } catch (DatabaseAccessException $failure) {
            self::assertStringNotContainsString($password, $failure->getMessage());
            self::assertStringNotContainsString(rawurlencode($password), $failure->getMessage());
        }
    }

    /** The database of the tests, with another password. */
    private static function testDatabase(string $password): DatabaseAccess
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $params = $connection->getParams();
        $driver = ($params['driver'] ?? '') === 'pdo_pgsql' ? 'postgresql' : 'mariadb';

        return new DatabaseAccess(
            $driver,
            (string) ($params['host'] ?? 'localhost'),
            isset($params['port']) ? (int) $params['port'] : null,
            (string) ($params['dbname'] ?? ''),
            (string) ($params['user'] ?? ''),
            $password,
        );
    }
}
