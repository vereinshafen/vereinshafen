<?php

namespace Vereinshafen\Core\Tests\Schema;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaEditor;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\Provider\DBALSchemaDiffProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Schema\OwnerGuard;

final class OwnerGuardTest extends KernelTestCase
{
    /** @return iterable<string, array{Closure(SchemaEditor): mixed, string|null}> a change => the table named in the refusal, null if accepted */
    public static function changes(): iterable
    {
        yield 'create an own table with a foreign key to core__area' => [
            static fn(SchemaEditor $schema) => $schema->addTable(
                self::table('alpha__new')->edit()
                    ->addColumn(Column::editor()->setUnquotedName('area_id')->setTypeName(Types::INTEGER)->create())
                    ->addForeignKeyConstraint(
                        ForeignKeyConstraint::editor()
                            ->setUnquotedName('fk_alpha__new_area')
                            ->setUnquotedReferencingColumnNames('area_id')
                            ->setUnquotedReferencedTableName('core__area')
                            ->setUnquotedReferencedColumnNames('id')
                            ->create()
                    )
                    ->create()
            ),
            null,
        ];
        yield 'change an own table' => [self::addColumn('alpha__item'), null];
        yield 'drop an own table' => [static fn(SchemaEditor $schema) => $schema->dropTableByUnquotedName('alpha__item'), null];
        yield 'create a table of the core' => [static fn(SchemaEditor $schema) => $schema->addTable(self::table('core__new')), 'core__new'];
        yield 'change a table of the core' => [self::addColumn('core__area'), 'core__area'];
        yield 'drop a table of the core' => [static fn(SchemaEditor $schema) => $schema->dropTableByUnquotedName('core__area'), 'core__area'];
        yield 'create a table of another module' => [static fn(SchemaEditor $schema) => $schema->addTable(self::table('beta__new')), 'beta__new'];
        yield 'change a table of another module' => [self::addColumn('beta__item'), 'beta__item'];
        yield 'create a table of a module whose id begins with the own one' => [static fn(SchemaEditor $schema) => $schema->addTable(self::table('alpha_extra__new')), 'alpha_extra__new'];
        yield 'drop a table of another module' => [static fn(SchemaEditor $schema) => $schema->dropTableByUnquotedName('beta__item'), 'beta__item'];
        yield 'drop an own table while creating another' => [
            static fn(SchemaEditor $schema) => $schema->dropTableByUnquotedName('alpha__item')->addTable(self::table('alpha__entry')),
            'alpha__item',
        ];
    }

    /** @param Closure(SchemaEditor): mixed $change */
    #[Test]
    #[DataProvider('changes')]
    public function MOD_08_OnlyOwnTablesMayChange(Closure $change, ?string $refused): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $schemaManager = $connection->createSchemaManager();
        $guard = new OwnerGuard(new DBALSchemaDiffProvider($schemaManager, $connection->getDatabasePlatform()), $schemaManager, 'alpha__');

        $before = Schema::editor()->setTables(self::table('core__area'), self::table('alpha__item'), self::table('beta__item'))->create();
        $editor = $before->edit();
        $change($editor);
        $after = $editor->create();

        if ($refused !== null) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($refused);
        }
        self::assertNotSame([], $guard->getSqlDiffToMigrate($before, $after));
    }

    /**
     * @param non-empty-string $table
     *
     * @return Closure(SchemaEditor): mixed
     */
    private static function addColumn(string $table): Closure
    {
        $note = Column::editor()->setUnquotedName('note')->setTypeName(Types::STRING)->setLength(100)->setNotNull(false)->create();

        return static fn(SchemaEditor $schema) => $schema->modifyTableByUnquotedName($table, static function (TableEditor $editor) use ($note): void {
            $editor->addColumn($note);
        });
    }

    /** @param non-empty-string $name */
    private static function table(string $name): Table
    {
        return Table::editor()
            ->setUnquotedName($name)
            ->setColumns(Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create())
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();
    }
}
