<?php

namespace Vereinshafen\Core\Backup;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Version;

/** manifest.json, the first entry of an archive. */
#[Autoconfigure(public: true)]
final readonly class BackupManifest
{
    public const int FORMAT = 2;

    /** The formats a restore accepts; 1 has no record of its entries. */
    public const array FORMATS = [1, 2];

    public function __construct(private Connection $connection, private ModuleStateFile $stateFile)
    {
    }

    /** @return array<string, mixed> */
    public function create(): array
    {
        $modules = [];
        $migrations = ['core' => $this->migrations('core')];
        foreach ($this->stateFile->read()->modules as $id => $entry) {
            if ($entry->enabled) {
                $modules[$id] = $entry->installedVersion;
                $migrations[$id] = $this->migrations($id);
            }
        }

        return [
            'format' => self::FORMAT,
            'application' => Version::CURRENT,
            'created' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'platform' => $this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'postgresql' : 'mariadb',
            'modules' => $modules,
            'migrations' => $migrations,
        ];
    }

    /** @return list<string> */
    private function migrations(string $owner): array
    {
        // The schema filter of the connection hides the version tables.
        $configuration = $this->connection->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn(): bool => true);
        try {
            $name = $owner . '__migration_versions';
            if (!$this->connection->createSchemaManager()->tablesExist([$name])) {
                return [];
            }

            // @phpstan-ignore vereinshafen.queryText (the table name comes from the schema and goes through quoteSingleIdentifier())
            return array_map('strval', $this->connection->fetchFirstColumn('SELECT version FROM ' . $this->connection->quoteSingleIdentifier($name) . ' ORDER BY version'));
        } finally {
            $configuration->setSchemaAssetsFilter($filter);
        }
    }
}
