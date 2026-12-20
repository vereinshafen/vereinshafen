<?php

namespace Vereinshafen\Core\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Provider\DBALSchemaDiffProvider;
use Doctrine\Migrations\Provider\SchemaDiffProvider;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleSourceInterface;

/** The schema step: runs the pending Doctrine Migrations of one owner. */
#[Autoconfigure(public: true)]
final class MigrationRunner
{
    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly ModuleSourceInterface $source,
    ) {
    }

    /**
     * @return list<string> the versions run
     */
    public function migrate(string $owner): array
    {
        // The connection's schema filter hides the version tables (for the schema comparison);
        // Doctrine Migrations must see them to know whether they exist.
        $configuration = $this->connection->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn(): bool => true);
        try {
            return $this->run($owner);
        } finally {
            $configuration->setSchemaAssetsFilter($filter);
        }
    }

    /**
     * @return list<string>
     */
    private function run(string $owner): array
    {
        if ($owner === 'core') {
            $namespace = 'Vereinshafen\Core\Migrations';
            $directory = $this->projectDir . '/migrations';
        } else {
            $entry = $this->kernel->registeredModules()->modules[$owner] ?? null;
            if ($entry === null) {
                throw new InvalidArgumentException(sprintf('Unknown migration owner "%s".', $owner));
            }
            $package = $this->source->packages($this->kernel->registeredModules())[$entry->package] ?? null;
            $directory = $package === null ? '' : $package->path . '/migrations';
            if (!is_dir($directory)) {
                return [];
            }
            $namespace = substr($entry->bundle, 0, (int) strrpos($entry->bundle, '\\')) . '\\Migrations';
        }
        $prefix = $owner . '__';

        $storage = new TableMetadataStorageConfiguration();
        $storage->setTableName($prefix . 'migration_versions');

        $configuration = new Configuration();
        $configuration->addMigrationsDirectory($namespace, $directory);
        $configuration->setMetadataStorageConfiguration($storage);
        $configuration->setAllOrNothing(false);
        $configuration->setTransactional(false);

        $factory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($this->connection));
        // Must be set before the first get*() call, which freezes the factory.
        $factory->setService(SchemaDiffProvider::class, new OwnerGuard(
            new DBALSchemaDiffProvider($this->connection->createSchemaManager(), $this->connection->getDatabasePlatform()),
            $this->connection->createSchemaManager(),
            $prefix
        ));
        $factory->getMetadataStorage()->ensureInitialized();

        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($factory->getVersionAliasResolver()->resolveVersionAlias('latest'));
        if (count($plan) === 0) {
            return [];
        }
        $factory->getMigrator()->migrate($plan, new MigratorConfiguration());

        return array_values(array_map(static fn($item) => (string) $item->getVersion(), $plan->getItems()));
    }
}
