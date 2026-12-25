<?php

namespace Vereinshafen\Core\Module;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Kernel;

/** The deleting steps of an uninstall; the manager checks the refusals first and holds the lock. */
final readonly class ModuleUninstall
{
    /** table => column of the key that starts with "<id>." */
    private const array KEYED = [
        'core__role_right' => 'right_key',
        'core__mail_template' => 'key',
        'core__setting' => 'name',
        'core__task_run' => 'key',
    ];

    public function __construct(
        private Actor $actor,
        private Connection $connection,
        private FileStorage $files,
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    public function preview(string $id, string $name, string $package): ModuleUninstallPreview
    {
        $counts = [];
        foreach (self::KEYED as $table => $column) {
            $counts[$table] = (int) $this->connection->fetchOne(
                // @phpstan-ignore vereinshafen.queryText (table and column come from the constant KEYED; the column goes through quoteSingleIdentifier())
                sprintf("SELECT COUNT(*) FROM %s WHERE %s LIKE ? ESCAPE '!'", $table, $this->connection->quoteSingleIdentifier($column)),
                [self::pattern($id)]
            );
        }

        return new ModuleUninstallPreview(
            $id,
            $name,
            array_keys($this->tables($id)),
            $counts['core__role_right'],
            $counts['core__mail_template'],
            $counts['core__setting'],
            count($this->fileIds($id)),
            array_map(basename(...), $this->folders($package)),
        );
    }

    public function run(string $id, string $package): void
    {
        $this->actor->require(CoreRights::MODULES_MANAGE);
        $this->dropTables($id);
        foreach (self::KEYED as $table => $column) {
            $this->connection->executeStatement(
                // @phpstan-ignore vereinshafen.queryText (table and column come from the constant KEYED; the column goes through quoteSingleIdentifier())
                sprintf("DELETE FROM %s WHERE %s LIKE ? ESCAPE '!'", $table, $this->connection->quoteSingleIdentifier($column)),
                [self::pattern($id)]
            );
        }
        foreach ($this->fileIds($id) as $fileId) {
            $this->files->delete($fileId);
        }

        $filesystem = new Filesystem();
        foreach ($this->folders($package) as $folder) {
            $away = $this->kernel->dataDir() . '/run/removed-' . bin2hex(random_bytes(6));
            $filesystem->mkdir(dirname($away));
            $filesystem->rename($folder, $away);
            $filesystem->remove($away);
        }
    }

    private static function pattern(string $id): string
    {
        return str_replace(['!', '_', '%'], ['!!', '!_', '!%'], $id) . '.%';
    }

    /** @return list<int> */
    private function fileIds(string $id): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT id FROM core__file WHERE owner = ? AND id NOT IN (SELECT file_id FROM core__mail_attachment) ORDER BY id',
            [$id]
        ));
    }

    /** @return list<string> paths of the folders of the package in <data dir>/modules/ */
    private function folders(string $package): array
    {
        $directory = $this->kernel->dataDir() . '/modules';
        $found = [];
        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
            if ($name[0] === '.' || !is_dir($directory . '/' . $name)) {
                continue;
            }
            try {
                if (InstalledModule::fromFolder($directory . '/' . $name)->package === $package) {
                    $found[] = $directory . '/' . $name;
                }
            } catch (ModuleFolderException) {
            }
        }

        return $found;
    }

    /**
     * The tables <id>__*, the version table included (the application's filter hides it).
     *
     * @return array<string, list<string>> table name (sorted) => names of its foreign keys
     */
    private function tables(string $id): array
    {
        $configuration = $this->connection->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn(): bool => true);
        try {
            $manager = $this->connection->createSchemaManager();
            $tables = [];
            foreach ($manager->introspectTables() as $table) {
                $name = $table->getName();
                if (str_starts_with(strtolower($name), $id . '__')) {
                    $tables[$name] = array_values(array_map(
                        static fn($key): string => $key->getName(),
                        $table->getForeignKeys()
                    ));
                }
            }
        } finally {
            $configuration->setSchemaAssetsFilter($filter);
        }
        ksort($tables);

        return $tables;
    }

    private function dropTables(string $id): void
    {
        $tables = $this->tables($id);
        if ($tables === []) {
            return;
        }
        $manager = $this->connection->createSchemaManager();
        foreach ($tables as $name => $keys) {
            foreach ($keys as $key) {
                $manager->dropForeignKey($key, $name);
            }
        }
        // The version table last.
        uksort($tables, static fn(string $a, string $b): int => str_ends_with($a, '__migration_versions') <=> str_ends_with($b, '__migration_versions'));
        foreach (array_keys($tables) as $name) {
            $manager->dropTable($name);
        }
    }
}
