<?php

namespace Vereinshafen\Core\Install;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PDO;
use Throwable;

final readonly class DatabaseAccess
{
    private const string MARIADB_MINIMUM = '11.8';

    /** @param 'mariadb'|'postgresql' $driver */
    public function __construct(
        public string $driver,
        public string $host,
        public ?int $port,
        public string $name,
        public string $user,
        public string $password,
    ) {
    }

    /** DATABASE_URL as written into .env.local.php: parts rawurlencode()d, then every % doubled (E114). */
    public function url(string $serverVersion): string
    {
        $mariadb = $this->driver === 'mariadb';
        $host = str_contains($this->host, ':') && !str_starts_with($this->host, '[') ? '[' . $this->host . ']' : $this->host;
        $url = sprintf(
            '%s://%s:%s@%s%s/%s?serverVersion=%s&charset=%s',
            $mariadb ? 'mysql' : 'postgresql',
            rawurlencode($this->user),
            rawurlencode($this->password),
            $host,
            $this->port === null ? '' : ':' . $this->port,
            rawurlencode($this->name),
            rawurlencode($serverVersion),
            $mariadb ? 'utf8mb4' : 'utf8',
        );

        return str_replace('%', '%%', $url);
    }

    /** Short form of the reported version: "11.8.10-MariaDB", "19.0"; throws UnsupportedDatabaseException for MySQL and MariaDB older than 11.8. */
    public static function serverVersion(string $reported, string $driver): string
    {
        if ($driver === 'postgresql') {
            if (preg_match('~^\d+(?:\.\d+)?~', $reported, $match) !== 1) {
                throw new DatabaseAccessException(sprintf('The server version "%s" is not recognised.', $reported));
            }

            return $match[0];
        }

        $version = preg_replace('~^5\.5\.5-~', '', $reported) ?? $reported;
        if (preg_match('~^(\d+\.\d+\.\d+)-MariaDB~i', $version, $match) !== 1) {
            throw new UnsupportedDatabaseException(sprintf('The server %s is not MariaDB; MariaDB %s or newer is required.', $reported, self::MARIADB_MINIMUM));
        }
        if (version_compare($match[1], self::MARIADB_MINIMUM, '<')) {
            throw new UnsupportedDatabaseException(sprintf('MariaDB %s is too old; MariaDB %s or newer is required.', $match[1], self::MARIADB_MINIMUM));
        }

        return $match[1] . '-MariaDB';
    }

    /** Connects and returns serverVersion(); throws DatabaseAccessException whose message never contains the password. */
    public function probe(): string
    {
        $mariadb = $this->driver === 'mariadb';
        $params = [
            'driver' => $mariadb ? 'pdo_mysql' : 'pdo_pgsql',
            'host' => $this->host,
            'dbname' => $this->name,
            'user' => $this->user,
            'password' => $this->password,
            'charset' => $mariadb ? 'utf8mb4' : 'utf8',
            'driverOptions' => [PDO::ATTR_TIMEOUT => 5],
        ];
        if ($this->port !== null) {
            $params['port'] = $this->port;
        }

        try {
            $connection = DriverManager::getConnection($params);
            $reported = $connection->fetchOne($mariadb ? 'SELECT VERSION()' : 'SHOW server_version');
            $connection->close();
        } catch (Throwable $failure) {
            throw new DatabaseAccessException($this->withoutPassword($failure->getMessage()), 0, null);
        }

        return self::serverVersion((string) $reported, $this->driver);
    }

    /** The URL of .env.local.php turned back into a DBAL connection (%% to %). */
    public static function connect(string $configuredUrl): Connection
    {
        $parser = new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']);

        return DriverManager::getConnection($parser->parse(str_replace('%%', '%', $configuredUrl)));
    }

    private function withoutPassword(string $message): string
    {
        if ($this->password === '') {
            return $message;
        }

        return str_replace([$this->password, rawurlencode($this->password), urlencode($this->password)], '***', $message);
    }
}
