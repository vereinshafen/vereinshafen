<?php

use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

// A git worktree gets a database of its own.
Vereinshafen\Core\Tests\Support\TestDatabase::scope(dirname(__DIR__));

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');
Vereinshafen\Core\Tests\Support\TestDatabase::useTestDatabase();

// The login throttling, its cache storage and the end of idle sessions read the time through these namespaces.
// A test switches the mocked clock on with ClockMock::withClockMock(); otherwise the real time is used.
// The functions must exist before the first call from these namespaces, so they are registered here.
ClockMock::register(Symfony\Component\RateLimiter\Policy\FixedWindowLimiter::class);
ClockMock::register(Symfony\Component\Security\Http\EventListener\LoginThrottlingListener::class);
ClockMock::register(Symfony\Component\Cache\CacheItem::class);
ClockMock::register(Symfony\Component\Cache\Adapter\FilesystemAdapter::class);
ClockMock::register(Symfony\Component\Cache\Traits\FilesystemTrait::class);
ClockMock::register(Symfony\Component\HttpFoundation\Session\Storage\MetadataBag::class);
ClockMock::register(Vereinshafen\Core\Security\IdleSessionListener::class);

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// The core schema of the test database is brought up once per run.
if (($_SERVER['APP_ENV'] ?? null) === 'test') {
    $kernel = new Vereinshafen\Core\Tests\Support\TestKernel('test', false, withoutModules: true);
    $kernel->boot();
    $connection = $kernel->getContainer()->get('database_connection');
    assert($connection instanceof Doctrine\DBAL\Connection);
    Vereinshafen\Core\Tests\Support\TestDatabase::ensure($connection);
    $runner = $kernel->getContainer()->get(Vereinshafen\Core\Schema\MigrationRunner::class);
    assert($runner instanceof Vereinshafen\Core\Schema\MigrationRunner);
    $runner->migrate('core');
    $kernel->shutdown();
}
