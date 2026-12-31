<?php

namespace Vereinshafen\Module;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Lock\LockFactory;

/**
 * Runs the pending migrations of the core and the enabled modules once per
 * cache directory. The cache directory changes with every module change, so
 * the marker file inside it says that this state has been migrated.
 */
final readonly class PendingMigrationRunner
{
    public function __construct(
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private LockFactory $lockFactory,
        #[Autowire('%kernel.cache_dir%/migrations-done')]
        private string $marker,
    ) {
    }

    #[AsEventListener(event: 'kernel.request', priority: 64)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->run();
        }
    }

    public function run(): void
    {
        if (is_file($this->marker)) {
            return;
        }

        $lock = $this->lockFactory->createLock('migrations');
        $lock->acquire(true);
        try {
            if (is_file($this->marker)) {
                return;
            }
            $storage = $this->migrations->getMetadataStorage();
            $storage->ensureInitialized();
            $calculator = $this->migrations->getMigrationPlanCalculator();
            // Not the alias "latest": it fails when only migrations of switched-off modules were executed.
            $executed = $storage->getExecutedMigrations();
            $pending = [];
            foreach ($calculator->getMigrations()->getItems() as $migration) {
                if (!$executed->hasMigration($migration->getVersion())) {
                    $pending[] = $migration->getVersion();
                }
            }
            $plan = $calculator->getPlanForVersions($pending, Direction::UP);
            $this->migrations->getMigrator()->migrate($plan, new MigratorConfiguration());
            touch($this->marker);
        } finally {
            $lock->release();
        }
    }
}
