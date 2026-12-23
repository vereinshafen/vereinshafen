<?php

namespace Vereinshafen\Core\Tests\Schema;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\MigrationVersions;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * An installation from before the login by e-mail address: the table of the
 * administrator has the column "username" with its unique index, and the
 * core migrations of the phase that removes them have not run yet.
 */
#[SkipDatabaseRollback]
final class AdminMigrationTest extends ModuleTestCase
{
    /** The newest core migration before the user name was removed; those after it are the update. */
    private const string LAST_BEFORE = 'Version20261221000000';

    private const string EMAIL = 'vorstand@example.org';

    private const string HASH = '$2y$13$abcdefghijklmnopqrstuuQ1e0x5o3l8dUjYb8z5yM6s2l1k0j9hW';

    #[Test]
    public function AUTH_01_MigrationKeepsAdministrator(): void
    {
        self::bootKernel(['withoutModules' => true]);
        $connection = self::connection();
        if (!self::hasUsername()) {
            $connection->executeStatement('ALTER TABLE core__admin ADD username VARCHAR(100) NOT NULL');
            $connection->executeStatement('CREATE UNIQUE INDEX uniq_core__admin_username ON core__admin (username)');
        }
        $connection->insert('core__admin', ['id' => 1, 'username' => 'vorstand', 'email' => self::EMAIL, 'password_hash' => self::HASH]);

        foreach (['first', 'second'] as $run) {
            MigrationVersions::forgetAfter(self::connection(), 'core', self::LAST_BEFORE);
            self::assertNotSame([], self::runner()->migrate('core'), sprintf('The %s run ran no migration.', $run));

            self::assertFalse(self::hasUsername(), sprintf('The user name is still there after the %s run.', $run));
            $indexes = array_map(
                static fn(string $name): string => strtolower($name),
                array_keys($connection->createSchemaManager()->introspectTable('core__admin')->getIndexes()),
            );
            self::assertNotContains('uniq_core__admin_username', $indexes, sprintf('The index of the user name is still there after the %s run.', $run));
            self::assertSame(
                [['email' => self::EMAIL, 'password_hash' => self::HASH]],
                $connection->fetchAllAssociative('SELECT email, password_hash FROM core__admin'),
                sprintf('The administrator changed in the %s run.', $run),
            );
        }
    }

    private static function hasUsername(): bool
    {
        return self::connection()->createSchemaManager()->introspectTable('core__admin')->hasColumn('username');
    }

    private static function runner(): MigrationRunner
    {
        $runner = self::getContainer()->get(MigrationRunner::class);
        self::assertInstanceOf(MigrationRunner::class, $runner);

        return $runner;
    }
}
