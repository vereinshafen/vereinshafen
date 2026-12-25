<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DatabaseObjectExistsException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use LogicException;

/**
 * Which database a test run uses. The bootstrap writes the full name, the one in DATABASE_URL plus "_test" and
 * TEST_TOKEN, into DATABASE_URL of the environment, so the kernel and the processes a test starts (the take-over and
 * module scripts, FrontDoor) read the same name without a rule of their own. TEST_TOKEN gets a part for the git
 * worktree the run is in and a part for the process of a parallel run, so that neither two worktrees nor two
 * processes share a database:
 * <name>_test (main checkout), <name>_test_wt_<worktree>, <name>_test_p<n>, <name>_test_wt_<worktree>_p<n>.
 */
final class TestDatabase
{
    /**
     * Sets TEST_TOKEN for this process and the processes it starts. A token that starts with "_" stays as it is:
     * it was set here before (a test that runs PHPUnit again) or chosen by hand.
     */
    public static function scope(string $projectDir): void
    {
        $token = $_SERVER['TEST_TOKEN'] ?? $_ENV['TEST_TOKEN'] ?? getenv('TEST_TOKEN');
        $token = is_string($token) ? $token : '';
        if (str_starts_with($token, '_')) {
            return;
        }

        $worktree = self::worktree($projectDir);
        $token = ($worktree === null ? '' : '_wt_' . $worktree) . ($token === '' ? '' : '_p' . $token);
        if ($token !== '') {
            $_SERVER['TEST_TOKEN'] = $_ENV['TEST_TOKEN'] = $token;
            putenv('TEST_TOKEN=' . $token);
        }
    }

    /**
     * Writes the full name of the test database into DATABASE_URL of this process and the processes it starts.
     * Applies once: a PHPUnit run started by a test inherits the name and the marker TEST_DATABASE_SCOPED, and keeps
     * the name as it is. Call it after the .env files are read.
     */
    public static function useTestDatabase(): void
    {
        $url = $_SERVER['DATABASE_URL'] ?? null;
        if (!is_string($url) || self::scoped()) {
            return;
        }
        $_SERVER['TEST_DATABASE_SCOPED'] = $_ENV['TEST_DATABASE_SCOPED'] = '1';
        putenv('TEST_DATABASE_SCOPED=1');

        $url = (string) preg_replace('~(://[^/]*/)([^?]*)~', '${1}${2}_test' . ($_SERVER['TEST_TOKEN'] ?? ''), $url, 1);
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $url;
        putenv('DATABASE_URL=' . $url);

        // A variable listed in SYMFONY_DOTENV_VARS counts as read from .env, and bootEnv of a child process would
        // read it again. Without the entry the value stays a real environment variable.
        $vars = $_SERVER['SYMFONY_DOTENV_VARS'] ?? null;
        if (is_string($vars)) {
            $vars = implode(',', array_diff(explode(',', $vars), ['DATABASE_URL']));
            $_SERVER['SYMFONY_DOTENV_VARS'] = $_ENV['SYMFONY_DOTENV_VARS'] = $vars;
            putenv('SYMFONY_DOTENV_VARS=' . $vars);
        }
    }

    private static function scoped(): bool
    {
        return isset($_SERVER['TEST_DATABASE_SCOPED']) || getenv('TEST_DATABASE_SCOPED') !== false;
    }

    /**
     * The name of the git worktree the project lies in, as a part of a database name; null in the main checkout
     * and outside of git. In a worktree .git is a file: "gitdir: <repository>/.git/worktrees/<name>".
     */
    public static function worktree(string $projectDir): ?string
    {
        $file = $projectDir . '/.git';
        if (!is_file($file) || preg_match('~^gitdir: .*/worktrees/([^/\r\n]+)\s*$~m', (string) file_get_contents($file), $match) !== 1) {
            return null;
        }

        $name = (string) preg_replace('~[^a-z0-9]+~', '_', strtolower($match[1]));
        if ($name === $match[1] && strlen($name) <= 30) {
            return $name;
        }

        // Shortened or with replaced characters: the hash keeps two worktrees apart.
        return substr($name, 0, 21) . '_' . substr(hash('xxh128', $match[1]), 0, 8);
    }

    /**
     * Creates the database of the connection if TEST_TOKEN is part of its name and it is missing. The one without
     * a token is created with the database server (compose.tools.yaml, the CI).
     */
    public static function ensure(Connection $connection): void
    {
        if (($_SERVER['TEST_TOKEN'] ?? '') === '') {
            return;
        }

        $params = $connection->getParams();
        $name = $params['dbname'] ?? null;
        if (!is_string($name) || $name === '') {
            return;
        }
        // The server is asked through a database that is always there.
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $params['dbname'] = 'postgres';
        } else {
            unset($params['dbname']);
        }
        $server = DriverManager::getConnection($params);
        try {
            $schemaManager = $server->createSchemaManager();
            if (!in_array($name, $schemaManager->listDatabases(), true)) {
                try {
                    $schemaManager->createDatabase($server->quoteSingleIdentifier($name));
                } catch (DatabaseObjectExistsException) {
                    // Another run was faster.
                }
            }
        } finally {
            $server->close();
        }
    }

    /**
     * Drops the test databases of the git worktree the project lies in, the ones of its parallel processes included,
     * and returns their names. In the main checkout it drops nothing: its databases stay for the next run.
     *
     * @return list<string>
     */
    public static function dropOfWorktree(string $projectDir, Connection $connection): array
    {
        $worktree = self::worktree($projectDir);
        $params = $connection->getParams();
        $name = $params['dbname'] ?? null;
        if ($worktree === null || !is_string($name) || $name === '') {
            return [];
        }
        $own = '~^' . preg_quote($name . '_test_wt_' . $worktree, '~') . '(_p\d+)?$~';

        // The server is asked through a database that is always there.
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $params['dbname'] = 'postgres';
        } else {
            unset($params['dbname']);
        }
        unset($params['url']);
        $server = DriverManager::getConnection($params);
        try {
            $schemaManager = $server->createSchemaManager();
            $dropped = [];
            foreach ($schemaManager->listDatabases() as $database) {
                if (preg_match($own, $database) === 1) {
                    $schemaManager->dropDatabase($server->quoteSingleIdentifier($database));
                    $dropped[] = $database;
                }
            }

            return $dropped;
        } finally {
            $server->close();
        }
    }

    /**
     * Drops every table that is not the core's and empties those of the core.
     * Only for a test without rollback; the others leave nothing behind.
     */
    public static function clean(Connection $connection): void
    {
        // The filter of the application hides the version tables.
        $connection->getConfiguration()->setSchemaAssetsFilter(static fn(): bool => true);
        $schemaManager = $connection->createSchemaManager();

        $references = [];
        foreach ($schemaManager->introspectTables() as $table) {
            $references[$table->getName()] = array_map(static fn($key): string => $key->getForeignTableName(), array_values($table->getForeignKeys()));
        }
        while ($references !== []) {
            // Tables another one refers to come after that one.
            $free = array_filter(
                array_keys($references),
                static fn(string $name): bool => !in_array($name, array_merge(...array_values(array_diff_key($references, [$name => true]))), true)
            );
            if ($free === []) {
                throw new LogicException('The tables refer to each other in a circle.');
            }
            foreach ($free as $name) {
                unset($references[$name]);
                if (!str_starts_with($name, 'core__')) {
                    $schemaManager->dropTable($name);
                } elseif ($name !== 'core__migration_versions') {
                    $connection->executeStatement('DELETE FROM ' . $name);
                }
            }
        }
    }
}
