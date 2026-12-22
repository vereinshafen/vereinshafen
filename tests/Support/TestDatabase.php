<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DatabaseObjectExistsException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Which database a test run uses. The test environment appends "_test" and TEST_TOKEN to the name in DATABASE_URL
 * (config/packages/doctrine.yaml); here TEST_TOKEN gets a part for the git worktree the run is in and a part for
 * the process of a parallel run, so that neither two worktrees nor two processes share a database:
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
}
