<?php

// Removes the test databases of the git worktree this checkout is, before the worktree goes ("Checkout cleanup" in
// CLAUDE.md). In the main checkout it removes nothing.
// Usage: docker compose -f compose.tools.yaml run --rm php php tests/drop-worktree-databases.php

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\Dotenv\Dotenv;
use Vereinshafen\Core\Tests\Support\TestDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

$projectDir = dirname(__DIR__);
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv($projectDir . '/.env');

$url = $_SERVER['DATABASE_URL'] ?? null;
if (!is_string($url)) {
    fwrite(STDERR, "DATABASE_URL is not set.\n");
    exit(1);
}
$parser = new DsnParser(['postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'mysql' => 'pdo_mysql']);
$connection = DriverManager::getConnection($parser->parse($url));
try {
    $dropped = TestDatabase::dropOfWorktree($projectDir, $connection);
} finally {
    $connection->close();
}
echo $dropped === [] ? "No test database of a worktree to remove.\n" : 'Removed: ' . implode(', ', $dropped) . "\n";
