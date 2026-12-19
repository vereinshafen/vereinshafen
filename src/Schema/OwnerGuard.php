<?php

namespace Vereinshafen\Core\Schema;

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Provider\SchemaDiffProvider;
use RuntimeException;

/**
 * Refuses a migration that would create, change or drop a table (or sequence)
 * without the prefix of its owner. Runs after up(), before any SQL is executed.
 */
final class OwnerGuard implements SchemaDiffProvider
{
    /** @param AbstractSchemaManager<*> $schemaManager */
    public function __construct(
        private readonly SchemaDiffProvider $inner,
        private readonly AbstractSchemaManager $schemaManager,
        private readonly string $prefix,
    ) {
    }

    public function createFromSchema(): Schema
    {
        return $this->inner->createFromSchema();
    }

    public function createToSchema(Schema $fromSchema): Schema
    {
        return $this->inner->createToSchema($fromSchema);
    }

    public function getSqlDiffToMigrate(Schema $fromSchema, Schema $toSchema): array
    {
        $diff = $this->schemaManager->createComparator()->compareSchemas($fromSchema, $toSchema);

        $names = [];
        foreach ([...$diff->getCreatedTables(), ...$diff->getDroppedTables()] as $table) {
            $names[] = $table->getName();
        }
        foreach ($diff->getAlteredTables() as $tableDiff) {
            $names[] = $tableDiff->getOldTable()->getName();
        }
        foreach ([...$diff->getCreatedSequences(), ...$diff->getDroppedSequences()] as $sequence) {
            $names[] = $sequence->getName();
        }
        foreach ($diff->getAlteredSequences() as $sequence) {
            $names[] = $sequence->getName();
        }

        $foreign = [];
        foreach ($names as $name) {
            // Names outside the default schema come as "schema.table"; a sequence may end in "_seq".
            $short = str_contains($name, '.') ? substr($name, strrpos($name, '.') + 1) : $name;
            if (!str_starts_with($short, $this->prefix)) {
                $foreign[] = $name;
            }
        }
        if ($foreign !== []) {
            throw new RuntimeException(sprintf('Migration refused: touches tables outside %s: %s', $this->prefix, implode(', ', array_unique($foreign))));
        }

        return $this->inner->getSqlDiffToMigrate($fromSchema, $toSchema);
    }
}
