<?php

namespace Vereinshafen\Core\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\BinaryType;
use Doctrine\DBAL\Types\BlobType;
use Doctrine\DBAL\Types\DateImmutableType;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\DateTimeType;
use Doctrine\DBAL\Types\DateType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\SmallIntType;
use Doctrine\DBAL\Types\TimeImmutableType;
use Doctrine\DBAL\Types\TimeType;
use Doctrine\DBAL\Types\Type;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleProcess;
use Vereinshafen\Core\Module\ModuleRunDue;
use Vereinshafen\Core\Module\ModuleRunReplay;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Security\AdminRepository;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Version;

/**
 * Restores an archive of BackupWriter in steps: "check", "files", "migrate:<owner>" for the core and every module of the
 * archive, "database", "assets".
 *
 * "check" refuses before anything is changed; "files" writes the data directory and spools the tables into run/restore-db;
 * "database" empties the tables and loads them in the order of their foreign keys; "assets" compiles the assets of the restored modules in a process of its own (where proc_open exists), else as a run request of the browser, which the page names while it is due ($ended: the browser reports that it has ended).
 */
#[Autoconfigure(public: true)]
final class BackupReader implements StepsInterface
{
    private const string LOCK_TABLE = 'core__lock';
    private const int PART_BYTES = 8 * 1024 * 1024;
    private const int CHECK_BYTES = 64 * 1024 * 1024;

    private string $archive = '';
    private bool $ended = false;

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    /** @var list<string>|null */
    private ?array $names = null;

    public function __construct(
        private readonly Actor $actor,
        private readonly Connection $connection,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly MigrationRunner $migrations,
        private readonly AdminRepository $admins,
        private readonly ModuleProcess $process,
        private readonly ModuleRunReplay $replay,
    ) {
    }

    public function forArchive(string $path, bool $ended = false): self
    {
        $copy = clone $this;
        $copy->archive = $path;
        $copy->ended = $ended;
        $copy->manifest = null;
        $copy->names = null;

        return $copy;
    }

    /** @return list<string> */
    public function steps(): array
    {
        if ($this->names === null) {
            $names = ['check', 'files', 'migrate:core'];
            $modules = $this->manifest()['modules'] ?? [];
            foreach (is_array($modules) ? array_keys($modules) : [] as $id) {
                $names[] = 'migrate:' . $id;
            }
            $names[] = 'database';
            $names[] = 'assets';
            $this->names = $names;
        }

        return $this->names;
    }

    public function work(string $step, ?array $data): ?array
    {
        $this->actor->requireSystem();
        TimeLimit::set(60);
        if (str_starts_with($step, 'migrate:')) {
            $this->migrations->migrate(substr($step, 8));

            return null;
        }
        if ($step === 'database') {
            $this->database();

            return null;
        }
        if ($step === 'assets') {
            // With the restored modules, which the running kernel does not know: in a process of its own, or
            // where none can be started as a run request of the browser; the step goes on until its result is known.
            if (function_exists('proc_open')) {
                $this->process->compileAssets($this->kernel->moduleStateFile()->read());
            } else {
                $token = is_string($data['token'] ?? null) ? $data['token'] : null;
                if ($token !== null) {
                    if ($this->replay->tokens()->result($token, $this->ended) === null) {
                        return $data;
                    }
                // A failed run request is swallowed: the next module change or update compiles.
                } else {
                    $this->replay->begin([]);
                    try {
                        $this->process->compileAssets($this->kernel->moduleStateFile()->read());
                    } catch (ModuleRunDue $due) {
                        return ['token' => $due->token, 'results' => []];
                    } finally {
                        $this->replay->end();
                    }
                }
            }
            $this->forgetSeen();

            return null;
        }
        if ($step === 'check') {
            if ($data === null) {
                $this->check();
            }

            $count = is_int($data['count'] ?? null) ? $data['count'] : 0;
            $last = is_string($data['last'] ?? null) ? $data['last'] : '';
            $record = is_string($data['record'] ?? null) ? $data['record'] : '';
            $state = $this->walk($data, static function (string $name, string $type, string $chunk, bool $finished) use (&$count, &$last, &$record): void {
                if (in_array(array_values(array_filter(explode('/', $name), static fn(string $part): bool => $part !== '' && $part !== '.'))[0] ?? '', BackupWriter::LEFT_OUT, true)) {
                    throw new UnsafeArchiveException(sprintf('The archive holds %s, a place a backup never fills.', $name));
                }
                if ($name === BackupWriter::RECORD) {
                    $record .= $chunk;
                } elseif ($finished) {
                    ++$count;
                }
                if ($finished) {
                    $last = $name;
                }
            }, self::CHECK_BYTES);
            if ($state !== null) {
                return $state + ['count' => $count, 'last' => $last, 'record' => $record];
            }
            if (($this->manifest()['format'] ?? null) === 2) {
                $recorded = $last === BackupWriter::RECORD ? json_decode($record, true) : null;
                $recorded = is_array($recorded) ? ($recorded['entries'] ?? null) : null;
                if ($recorded === null) {
                    throw new UnsafeArchiveException('The archive is incomplete: it does not end with the record of its entries.');
                }
                if ($recorded !== $count) {
                    throw new UnsafeArchiveException(sprintf('The archive is incomplete: it holds %d entries, the record says %s.', $count, is_int($recorded) ? (string) $recorded : '?'));
                }
            }

            return null;
        }

        return $this->files($data);
    }

    /**
     * The restored folders have new times, so their stored fingerprints no longer fit and the take-over of every
     * switched-on module would start. The archive's folders are what was running: the fingerprints are forgotten,
     * and the next look stores the new ones for folders with the same reference.
     */
    private function forgetSeen(): void
    {
        $file = $this->kernel->moduleStateFile();
        $file->exclusive(function () use ($file): void {
            $state = $file->read();
            if ($state->seen !== []) {
                $file->write($state->withSeen([]));
            }
        });
    }

    private function check(): void
    {
        if ($this->admins->exists()) {
            throw new RestoreRefusedException('The installation has an administrator; a backup is restored only into an empty installation.');
        }
        $application = $this->manifest()['application'] ?? null;
        if (!is_string($application) || version_compare($application, Version::CURRENT, '>')) {
            throw new RestoreRefusedException(sprintf('The archive is of the application version %s, newer than the running %s.', is_string($application) ? $application : '?', Version::CURRENT));
        }
    }

    /** @return array<string, mixed> the manifest, the first entry of the archive */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }
        $first = null;
        $content = '';
        (new TarReader($this->archive))->read(static function (string $name, string $type, string $chunk) use (&$first, &$content): void {
            $first ??= $name;
            if ($name === 'manifest.json' && $type === 'file') {
                $content .= $chunk;
            }
        }, 1);
        $manifest = $first === 'manifest.json' ? json_decode($content, true) : null;
        if (!is_array($manifest) || !in_array($manifest['format'] ?? null, BackupManifest::FORMATS, true)) {
            throw new RestoreRefusedException('The file is not an archive of vereinshafen:backup:create.');
        }

        return $this->manifest = $manifest;
    }

    /**
     * Reads members from the saved place; returns the place to go on from, or null at the end.
     *
     * @param array<string, mixed>|null $data
     *
     * @return array<string, mixed>|null
     */
    private function walk(?array $data, callable $entry, int $bytes): ?array
    {
        $state = ['entry' => $data['entry'] ?? null, 'pax' => $data['pax'] ?? null];
        $reader = new TarReader($this->archive, is_int($data['offset'] ?? null) ? $data['offset'] : 0, $state);
        $next = $reader->read($entry, $bytes);

        return $next < 0 ? null : ['offset' => $next] + $reader->state();
    }

    /**
     * @param array<string, mixed>|null $data
     *
     * @return array<string, mixed>|null
     */
    private function files(?array $data): ?array
    {
        $root = $this->kernel->dataDir();
        $written = is_int($data['written'] ?? null) ? $data['written'] : 0;
        /** @var resource|null $handle */
        $handle = null;
        $filesystem = new Filesystem();
        if ($data === null) {
            // Rows spooled by an earlier, failed restore must not be loaded.
            $filesystem->remove($root . '/run/restore-db');
        }
        $entry = function (string $name, string $type, string $chunk, bool $last) use (&$handle, &$written, $root, $filesystem): void {
            if ($name === 'manifest.json' || $name === BackupWriter::RECORD || $name === 'db') {
                return;
            }
            $target = str_starts_with($name, 'db/') ? $root . '/run/restore-db/' . substr($name, 3) : $root . '/' . $name;
            if ($type === 'dir') {
                $filesystem->mkdir($target);

                return;
            }
            if ($handle === null) {
                $filesystem->mkdir(dirname($target));
                // After an interrupted call the entry is written again from where the saved state left it.
                $opened = fopen($target, $written === 0 ? 'wb' : 'r+b');
                if ($opened === false) {
                    throw new RuntimeException(sprintf('%s cannot be written.', $name));
                }
                fseek($opened, $written);
                $handle = $opened;
            }
            fwrite($handle, $chunk);
            $written += strlen($chunk);
            ftruncate($handle, max(0, $written));
            if ($last) {
                fclose($handle);
                $handle = null;
                $written = 0;
            }
        };
        try {
            $state = $this->walk($data, $entry, self::PART_BYTES);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $state === null ? null : ['written' => $written] + $state;
    }

    private function database(): void
    {
        $manager = $this->connection->createSchemaManager();
        /** @var array<string, Table> $tables */
        $tables = [];
        foreach ($manager->listTableNames() as $name) {
            if ($name !== self::LOCK_TABLE) {
                $tables[$name] = $manager->introspectTable($name);
            }
        }
        $order = $this->order($tables);
        $spool = $this->kernel->dataDir() . '/run/restore-db';

        $this->connection->transactional(function () use ($tables, $order, $spool): void {
            foreach (array_reverse($order) as $name) {
                foreach ($tables[$name]->getForeignKeys() as $key) {
                    if ($key->getForeignTableName() === $name) {
                        $columns = array_map(fn(string $column): string => $this->connection->quoteSingleIdentifier($column) . ' = NULL', $key->getLocalColumns());
                        // @phpstan-ignore vereinshafen.queryText (table and column names come from the schema and go through quoteSingleIdentifier())
                        $this->connection->executeStatement(sprintf('UPDATE %s SET %s', $this->connection->quoteSingleIdentifier($name), implode(', ', $columns)));
                    }
                }
                // @phpstan-ignore vereinshafen.queryText (the table name comes from the schema and goes through quoteSingleIdentifier())
                $this->connection->executeStatement('DELETE FROM ' . $this->connection->quoteSingleIdentifier($name));
            }
            foreach ($order as $name) {
                if (is_file($spool . '/' . $name . '.jsonl')) {
                    $this->load($tables[$name], $spool . '/' . $name . '.jsonl');
                }
            }
            if ($this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                foreach ($tables as $table) {
                    $this->continueSequence($table);
                }
            }
        });
        (new Filesystem())->remove($spool);
    }

    /**
     * @param array<string, Table> $tables
     *
     * @return list<string> the tables, those a table refers to before it
     */
    private function order(array $tables): array
    {
        $order = [];
        $visit = static function (string $name) use (&$visit, &$order, $tables): void {
            if (isset($order[$name])) {
                return;
            }
            $order[$name] = false;
            foreach ($tables[$name]->getForeignKeys() as $key) {
                $other = $key->getForeignTableName();
                if ($other !== $name && isset($tables[$other])) {
                    $visit($other);
                }
            }
            unset($order[$name]);
            $order[$name] = true;
        };
        foreach (array_keys($tables) as $name) {
            $visit($name);
        }

        return array_keys($order);
    }

    private function load(Table $table, string $path): void
    {
        $identifier = $this->connection->quoteSingleIdentifier($table->getName());
        $selfColumns = [];
        foreach ($table->getForeignKeys() as $key) {
            if ($key->getForeignTableName() === $table->getName()) {
                array_push($selfColumns, ...$key->getLocalColumns());
            }
        }
        $primary = $table->getPrimaryKey()?->getColumns() ?? [];
        /** @var list<array{0: array<string, mixed>, 1: array<string, mixed>}> $later */
        $later = [];

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('%s cannot be read.', $path));
        }
        try {
            while (($line = fgets($handle)) !== false) {
                $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if (!is_array($row)) {
                    continue;
                }
                // Only the columns of the archive that the schema knows.
                $values = [];
                $types = [];
                foreach ($table->getColumns() as $column) {
                    if (array_key_exists($column->getName(), $row)) {
                        $values[$column->getName()] = $this->convert($column->getType(), $row[$column->getName()]);
                        $types[$column->getName()] = $column->getType()->getBindingType();
                    }
                }
                $deferred = [];
                foreach ($selfColumns as $column) {
                    if (($values[$column] ?? null) !== null) {
                        $deferred[$column] = $values[$column];
                        $values[$column] = null;
                    }
                }
                if ($deferred !== [] && $primary !== []) {
                    $later[] = [array_intersect_key($values, array_flip($primary)), $deferred];
                }
                $this->connection->executeStatement(
                    // @phpstan-ignore vereinshafen.queryText (table and column names come from the schema and go through quoteSingleIdentifier())
                    sprintf(
                        'INSERT INTO %s (%s) VALUES (%s)',
                        $identifier,
                        implode(', ', array_map($this->connection->quoteSingleIdentifier(...), array_keys($values))),
                        implode(', ', array_fill(0, count($values), '?'))
                    ),
                    array_values($values),
                    array_values($types)
                );
            }
        } finally {
            fclose($handle);
        }

        // The second pass: rows that refer to rows of their own table, which exist now.
        foreach ($later as [$key, $deferred]) {
            $set = array_map(fn(string $column): string => $this->connection->quoteSingleIdentifier($column) . ' = ?', array_keys($deferred));
            $where = array_map(fn(string $column): string => $this->connection->quoteSingleIdentifier($column) . ' = ?', array_keys($key));
            $params = [...array_values($deferred), ...array_values($key)];
            $bound = [];
            foreach ([...array_keys($deferred), ...array_keys($key)] as $column) {
                $bound[] = $table->getColumn($column)->getType()->getBindingType();
            }
            // @phpstan-ignore vereinshafen.queryText (table and column names come from the schema and go through quoteSingleIdentifier())
            $this->connection->executeStatement(sprintf('UPDATE %s SET %s WHERE %s', $identifier, implode(', ', $set), implode(' AND ', $where)), $params, $bound);
        }
    }

    private function convert(Type $type, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        $platform = $this->connection->getDatabasePlatform();
        if (is_string($value) && ($type instanceof BlobType || $type instanceof BinaryType)) {
            return base64_decode($value, true);
        }
        if (is_string($value) && ($type instanceof DateTimeType || $type instanceof DateTimeImmutableType || $type instanceof DateType || $type instanceof DateImmutableType || $type instanceof TimeType || $type instanceof TimeImmutableType)) {
            $value = $type->convertToPHPValue($value, $platform);
        }

        return $type->convertToDatabaseValue($value, $platform);
    }

    /** The next generated id of a table comes behind the highest restored one. */
    private function continueSequence(Table $table): void
    {
        $columns = $table->getPrimaryKey()?->getColumns() ?? [];
        if (count($columns) !== 1) {
            return;
        }
        $type = $table->getColumn($columns[0])->getType();
        if (!$type instanceof IntegerType && !$type instanceof BigIntType && !$type instanceof SmallIntType) {
            return;
        }
        $column = $this->connection->quoteSingleIdentifier($columns[0]);
        $this->connection->executeQuery(
            // @phpstan-ignore vereinshafen.queryText (table and column names come from the schema and go through quoteSingleIdentifier())
            sprintf('SELECT setval(pg_get_serial_sequence(?, ?), COALESCE(MAX(%1$s), 1), MAX(%1$s) IS NOT NULL) FROM %2$s', $column, $this->connection->quoteSingleIdentifier($table->getName())),
            [$this->connection->quoteSingleIdentifier($table->getName()), $columns[0]]
        )->fetchOne();
    }
}
