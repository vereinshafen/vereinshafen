<?php

namespace Vereinshafen\Core\Backup;

use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\TransactionIsolationLevel;
use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\DateImmutableType;
use Doctrine\DBAL\Types\DateType;
use Doctrine\DBAL\Types\TimeImmutableType;
use Doctrine\DBAL\Types\TimeType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Step\StepsInterface;

/**
 * Writes the archive in steps: "manifest", "database", "files", "finish".
 *
 * Into <archive>.part, which "finish" renames. A step's first call (no data) only returns the length the
 * archive has; every later call cuts the archive back to that length, so a repeated call writes the same again.
 * "files" saves where it is after a part of about 8 MiB.
 */
#[Autoconfigure(public: true)]
final class BackupWriter implements StepsInterface
{
    private const string LOCK_TABLE = 'core__lock';
    private const int PART_BYTES = 8 * 1024 * 1024;

    /** The last entry of an archive: the number of the file and folder entries before it. */
    public const string RECORD = 'end.json';

    /** In the data directory but not in a backup. */
    public const array LEFT_OUT = ['backups', 'restore', 'run', 'emergency', 'locks', 'installed.json'];

    private string $archive = '';

    /** @var list<string>|null */
    private ?array $names = null;

    public function __construct(
        private readonly Actor $actor,
        private readonly EntityManagerInterface $entities,
        private readonly Connection $connection,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly BackupManifest $manifest,
    ) {
    }

    public function forArchive(string $path): self
    {
        $copy = clone $this;
        $copy->archive = $path;
        $copy->names = null;

        return $copy;
    }

    /** @return list<string> */
    public function steps(): array
    {
        return $this->names ??= [
            'manifest',
            'database',
            'files',
            'finish',
        ];
    }

    public function work(string $step, ?array $data): ?array
    {
        $this->actor->require(CoreRights::BACKUP);
        TimeLimit::set(60);
        $part = $this->archive . '.part';
        if ($step === 'finish') {
            @unlink($part . '.tables');
            if (!rename($part, $this->archive)) {
                throw new RuntimeException(sprintf('The archive %s cannot be completed.', $this->archive));
            }

            return null;
        }
        if ($step === 'manifest') {
            (new Filesystem())->mkdir(dirname($this->archive));
            $writer = new TarWriter($part);
            $writer->addString('manifest.json', json_encode($this->manifest->create(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $writer->endMember();

            return null;
        }
        if ($data === null) {
            clearstatcache(true, $part);

            return ['length' => (int) filesize($part)];
        }

        $writer = new TarWriter($part, is_int($data['length'] ?? null) ? $data['length'] : 0);
        if ($step === 'files') {
            return $this->files($writer, $data, $part . '.tables');
        }
        $count = $this->database($writer);
        file_put_contents($part . '.tables', (string) $count);
        $writer->endMember();

        return null;
    }

    /** @return array<string, array<string, Type>> table => column => type */
    private function tables(): array
    {
        // The tables of the entities have the types their mapping declares: fields, join columns, join tables.
        $tables = [];
        foreach ($this->entities->getMetadataFactory()->getAllMetadata() as $class) {
            if ($class->isMappedSuperclass || $class->isEmbeddedClass) {
                continue;
            }
            foreach ($class->fieldMappings as $field) {
                $tables[$class->getTableName()][$field->columnName] = Type::getType($field->type);
            }
            foreach ($class->associationMappings as $association) {
                $target = $this->entities->getClassMetadata($association->targetEntity);
                if ($association->isToOneOwningSide()) {
                    foreach ($association->joinColumns as $column) {
                        $tables[$class->getTableName()][$column->name] = $this->referencedType($target, $column->referencedColumnName);
                    }
                } elseif ($association->isManyToManyOwningSide()) {
                    foreach ($association->joinTable->joinColumns as $column) {
                        $tables[$association->joinTable->name][$column->name] = $this->referencedType($class, $column->referencedColumnName);
                    }
                    foreach ($association->joinTable->inverseJoinColumns as $column) {
                        $tables[$association->joinTable->name][$column->name] = $this->referencedType($target, $column->referencedColumnName);
                    }
                }
            }
        }
        // The tables no entity maps (the queue of the messenger, settings, task runs) have the types the database reports.
        $manager = $this->connection->createSchemaManager();
        foreach ($manager->listTableNames() as $name) {
            if (!isset($tables[$name]) && $name !== self::LOCK_TABLE && !str_ends_with($name, '__migration_versions')) {
                foreach ($manager->introspectTable($name)->getColumns() as $column) {
                    $tables[$name][$column->getName()] = $column->getType();
                }
            }
        }
        ksort($tables);

        return $tables;
    }

    /** All tables from one snapshot: a transaction of level REPEATABLE READ. */
    private function database(TarWriter $writer): int
    {
        $nested = $this->connection->isTransactionActive();
        $level = $this->connection->getTransactionIsolation();
        if (!$nested) {
            $this->connection->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
        }
        $this->connection->beginTransaction();
        try {
            $tables = array_keys($this->tables());
            foreach ($tables as $table) {
                $this->table($writer, $table);
            }
        } finally {
            $this->connection->rollBack();
            if (!$nested) {
                $this->connection->setTransactionIsolation($level);
            }
        }

        return count($tables);
    }

    /**
     * The type of a column a join column refers to; that column is a field or itself a join column.
     *
     * @param ClassMetadata<object> $class
     */
    private function referencedType(ClassMetadata $class, string $column): Type
    {
        $field = $class->getFieldForColumn($column);
        if ($class->hasField($field)) {
            return Type::getType((string) $class->getTypeOfField($field));
        }
        $association = $class->getAssociationMapping($field);
        if (!$association->isToOneOwningSide()) {
            throw new RuntimeException(sprintf('The column "%s" of %s refers to no field.', $column, $class->getName()));
        }

        return $this->referencedType($this->entities->getClassMetadata($association->targetEntity), $association->joinColumns[0]->referencedColumnName);
    }

    /** The rows as db/<table>.jsonl: values through the declared types, so both databases give the same text. */
    private function table(TarWriter $writer, string $table): void
    {
        $columns = $this->tables()[$table] ?? throw new RuntimeException(sprintf('Unknown table "%s".', $table));
        $platform = $this->connection->getDatabasePlatform();
        $names = array_map($this->connection->quoteSingleIdentifier(...), array_keys($columns));
        $path = $this->archive . '.table';
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('%s cannot be written.', $path));
        }
        try {
            // @phpstan-ignore vereinshafen.queryText (table and column names come from the schema and go through quoteSingleIdentifier())
            foreach ($this->connection->iterateAssociative(sprintf('SELECT %s FROM %s', implode(', ', $names), $this->connection->quoteSingleIdentifier($table))) as $row) {
                $values = [];
                foreach ($columns as $name => $type) {
                    $value = $type->convertToPHPValue($row[$name], $platform);
                    if ($value instanceof DateTimeInterface) {
                        $value = $value->format(($type instanceof DateType || $type instanceof DateImmutableType) ? 'Y-m-d' : (($type instanceof TimeType || $type instanceof TimeImmutableType) ? 'H:i:s' : 'Y-m-d H:i:s'));
                    } elseif (is_int($value) && $type instanceof BigIntType) {
                        $value = (string) $value;
                    } elseif (is_resource($value)) {
                        $value = base64_encode((string) stream_get_contents($value));
                    }
                    $values[$name] = $value;
                }
                fwrite($handle, json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
            }
            fclose($handle);
            $writer->addFile('db/' . $table . '.jsonl', $path);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($path);
        }
    }

    /**
     * Writes entries of the data directory in the order of their paths until about a part is written, then ends the member.
     *
     * @param array<string, mixed> $data length: where the archive is cut back to; next: the path to continue at; offset: how much of it is written
     *
     * @return array<string, mixed>|null
     */
    private function files(TarWriter $writer, array $data, string $tablesFile): ?array
    {
        $root = $this->kernel->dataDir();
        $next = is_string($data['next'] ?? null) ? $data['next'] : '';
        $offset = is_int($data['offset'] ?? null) ? $data['offset'] : 0;
        $size = is_int($data['size'] ?? null) ? $data['size'] : 0;
        $written = 0;
        $count = is_int($data['count'] ?? null) ? $data['count'] : 1 + (int) @file_get_contents($tablesFile);
        if ($offset > 0 && (!is_file($root . '/' . $next) || filesize($root . '/' . $next) !== $size)) {
            // The file was deleted or changed since its header was written: the entry is completed with zeros, so the archive stays readable.
            $length = min($size - $offset, self::PART_BYTES);
            $writer->addZeros($length, $size, $offset + $length >= $size);
            if ($offset + $length < $size) {
                return ['length' => $writer->endMember(), 'next' => $next, 'offset' => $offset + $length, 'size' => $size, 'count' => $count];
            }
            $next .= "\0";
            $offset = 0;
        }
        $paths = $this->paths($root);
        foreach ($paths as $index => $path) {
            if (strcmp($path, $next) < 0) {
                continue;
            }
            $full = $root . '/' . $path;
            if (is_dir($full)) {
                $writer->addDirectory($path);
                ++$count;

                continue;
            }
            $from = $path === $next ? $offset : 0;
            $total = (int) filesize($full);
            $length = min($total - $from, max(1, self::PART_BYTES - $written));
            $writer->addFile($path, $full, $from, $length);
            if ($from === 0) {
                ++$count;
            }
            $written += $length;
            if ($from + $length < $total) {
                return ['length' => $writer->endMember(), 'next' => $path, 'offset' => $from + $length, 'size' => $total, 'count' => $count];
            }
            if ($written >= self::PART_BYTES) {
                $rest = $paths[$index + 1] ?? null;

                return $rest === null ? $this->ended($writer, $count) : ['length' => $writer->endMember(), 'next' => $rest, 'offset' => 0, 'size' => 0, 'count' => $count];
            }
        }

        return $this->ended($writer, $count);
    }

    private function ended(TarWriter $writer, int $count): null
    {
        $writer->addString(self::RECORD, json_encode(['entries' => $count], JSON_THROW_ON_ERROR));
        $writer->endMember();

        return null;
    }

    /** @return list<string> the folders and files of the data directory in the order of their paths */
    private function paths(string $root): array
    {
        $paths = [];
        $walk = static function (string $folder) use (&$walk, &$paths, $root): void {
            foreach (scandir($folder) ?: [] as $name) {
                $full = $folder . '/' . $name;
                $path = substr($full, strlen($root) + 1);
                if ($name === '.' || $name === '..' || ($folder === $root && in_array($name, self::LEFT_OUT, true)) || is_link($full)) {
                    continue;
                }
                if (is_dir($full)) {
                    $paths[] = $path;
                    $walk($full);
                } elseif (is_file($full) && !str_ends_with($name, '.tmp')) {
                    $paths[] = $path;
                }
            }
        };
        if (is_dir($root)) {
            $walk($root);
        }
        sort($paths, SORT_STRING);

        return $paths;
    }
}
