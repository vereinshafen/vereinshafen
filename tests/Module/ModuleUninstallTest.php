<?php

namespace Vereinshafen\Core\Tests\Module;

use Closure;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Module\CoreModuleSwitchException;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleDependencyException;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleRunningException;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** A switched-off module is uninstalled with its tables, what the core keeps for it and its folder. */
final class ModuleUninstallTest extends ModuleTestCase
{
    /**
     * The rows the core keeps under a key: table => column of the key.
     */
    private const array KEYED = [
        'core__role_right' => 'right_key',
        'core__mail_template' => 'key',
        'core__setting' => 'name',
        'core__task_run' => 'key',
    ];

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_25_UninstallDeletesTheModule(): void
    {
        // The id of the other module matches the first one's when "_" is taken as a wildcard.
        $gone = self::moduleWithTable('gamma_x');
        $kept = self::moduleWithTable('gammaxx');
        self::writeState((new ModuleState())->with(self::entry($gone, false))->with(self::entry($kept, false)));
        self::manager()->enable('gamma_x');
        self::manager()->enable('gammaxx');
        self::manager()->disable('gamma_x');

        $container = self::getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Technik', ['core.roles.manage', 'gamma_x.edit', 'gammaxx.edit']), 'member:1', null);
        $connection = self::connection();
        foreach (['gamma_x', 'gammaxx', 'core'] as $owner) {
            $connection->insert('core__mail_template', [$connection->quoteSingleIdentifier('key') => $owner . '.welcome', 'subject' => 'Moin', 'body' => 'Willkommen']);
            $connection->insert('core__setting', ['name' => $owner . '.colour', 'value' => 'blau', 'secret' => false], ['secret' => Types::BOOLEAN]);
            $connection->insert('core__task_run', [$connection->quoteSingleIdentifier('key') => $owner . '.cleanup', 'last_run_at' => '2026-12-20 10:00:00']);
        }
        $storage = $container->get(FileStorage::class);
        self::assertInstanceOf(FileStorage::class, $storage);
        $source = self::outsideDir() . '/Liste.txt';
        (new Filesystem())->dumpFile($source, 'Liste der Boote');
        $ownFile = $storage->store('gamma_x', $source);
        $attachedFile = $storage->store('gamma_x', $source);
        $otherFile = $storage->store('gammaxx', $source);
        $connection->insert('core__mail_message', ['recipient' => 'a@example.org', 'subject' => 'Liste', 'body' => 'Anbei', 'state' => 'sent', 'attempts' => 1, 'created_at' => '2026-12-20 10:00:00']);
        $connection->insert('core__mail_attachment', ['message_id' => (int) $connection->lastInsertId(), 'file_id' => $attachedFile->getId()]);
        $backup = self::dataDir() . '/backups/vereinshafen-backup-2026-12-20.tar.gz';
        (new Filesystem())->dumpFile($backup, 'the bytes of an older backup');

        self::assertNotSame([], self::tablesOf('gamma_x'));
        $keys = self::keys();
        foreach (self::KEYED as $table => $column) {
            self::assertNotSame([], self::ownedBy('gamma_x', $keys[$table]), sprintf('The test stored nothing of the module in %s.', $table));
        }
        $files = self::fileIds();
        $otherTables = self::tablesOf('gammaxx');
        $coreTables = self::tablesOf('core');
        $otherEntry = self::readState()->modules['gammaxx'];
        foreach ([$ownFile, $attachedFile, $otherFile] as $file) {
            self::assertFileExists(self::contentOf($file));
        }

        self::manager()->uninstall('gamma_x');

        self::assertSame([], self::tablesOf('gamma_x'), 'Tables of the module, or its migration record, are left.');
        self::assertSame($otherTables, self::tablesOf('gammaxx'), 'Tables of the other module are gone.');
        self::assertSame($coreTables, self::tablesOf('core'));
        $after = self::keys();
        foreach (self::KEYED as $table => $column) {
            self::assertSame(array_values(array_diff($keys[$table], self::ownedBy('gamma_x', $keys[$table]))), $after[$table], sprintf('%s does not hold exactly the rows of others.', $table));
        }
        self::assertSame(array_values(array_diff($files, [$ownFile->getId()])), self::fileIds(), 'The stored files are not those of others and the one attached to a mail.');
        self::assertFileDoesNotExist(self::contentOf($ownFile));
        self::assertFileExists(self::contentOf($attachedFile));
        self::assertFileExists(self::contentOf($otherFile));
        self::assertSame('the bytes of an older backup', (new Filesystem())->readFile($backup));

        $state = self::readState();
        self::assertArrayNotHasKey('gamma_x', $state->modules);
        self::assertArrayNotHasKey($gone->package, $state->seen);
        self::assertEquals($otherEntry, $state->modules['gammaxx']);
        self::assertDirectoryDoesNotExist($gone->path);
        self::assertDirectoryExists($kept->path);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_25_ModuleCanBeInstalledAfresh(): void
    {
        $gamma = self::moduleWithTable('gamma');
        self::writeState((new ModuleState())->with(self::entry($gamma, false)));
        self::manager()->enable('gamma');
        self::connection()->insert('gamma__item', ['id' => 1]);
        self::manager()->disable('gamma');
        $copy = self::copyOutside($gamma);

        self::manager()->uninstall('gamma');
        (new Filesystem())->mirror($copy->path, $gamma->path);

        self::ensureKernelShutdown();
        $client = self::createClient();
        AdminFixture::logIn($client);
        $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $modules = self::readState()->modules;
        self::assertArrayHasKey('gamma', $modules, 'The module copied in again is not listed.');
        self::assertFalse($modules['gamma']->enabled);

        self::manager()->enable('gamma');

        self::assertTrue(self::readState()->modules['gamma']->enabled);
        self::assertContains('gamma__item', self::tablesOf('gamma'), 'The migrations did not run anew.');
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM gamma__item'));
    }

    /** @return iterable<string, array{Closure(): array{string, string}, class-string<Throwable>}> sets up the module and returns its id and folder; the refusal */
    public static function refusedModules(): iterable
    {
        yield 'core module' => [static function (): array {
            $core = self::writePackage('gamma', delivered: true);
            self::writeState((new ModuleState())->with(self::entry($core)));

            return ['gamma', $core->path];
        }, CoreModuleSwitchException::class];
        yield 'switched on' => [static function (): array {
            self::install(on: ['alpha']);

            return ['alpha', self::dataDir() . '/modules/alpha'];
        }, ModuleRunningException::class];
        yield 'required by an installed module' => [static function (): array {
            // beta requires alpha; both are switched off.
            self::install(on: [], off: ['alpha', 'beta']);

            return ['alpha', self::dataDir() . '/modules/alpha'];
        }, ModuleDependencyException::class];
    }

    /**
     * @param Closure(): array{string, string} $module
     * @param class-string<Throwable>          $refusal
     */
    #[Test]
    #[DataProvider('refusedModules')]
    public function MOD_25_UninstallIsRefused(Closure $module, string $refusal): void
    {
        [$id, $folder] = $module();
        self::connection()->insert('core__setting', ['name' => $id . '.colour', 'value' => 'blau', 'secret' => false], ['secret' => Types::BOOLEAN]);
        $stateJson = (new Filesystem())->readFile(self::dataDir() . '/modules.json');
        $packages = self::folderNames(self::dataDir() . '/modules');
        $delivered = self::folderNames(self::dataDir() . '/delivered');

        try {
            self::manager()->uninstall($id);
            self::fail('Uninstalling was not refused.');
        } catch (Throwable $thrown) {
            self::assertInstanceOf($refusal, $thrown);
        }

        self::assertSame($stateJson, (new Filesystem())->readFile(self::dataDir() . '/modules.json'));
        self::assertSame($packages, self::folderNames(self::dataDir() . '/modules'));
        self::assertSame($delivered, self::folderNames(self::dataDir() . '/delivered'));
        self::assertDirectoryExists($folder);
        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM core__setting WHERE name = ?', [$id . '.colour']));
    }

    /** A written package whose migration creates the table <id>__item. */
    private static function moduleWithTable(string $id): InstalledModule
    {
        $module = self::writePackage($id);
        foreach (self::itemMigration($module, $id) as $path => $content) {
            (new Filesystem())->dumpFile($module->path . '/' . $path, $content);
        }

        return InstalledModule::fromFolder($module->path);
    }

    /** The manager of an application started with the current modules.json. */
    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }

    /**
     * The tables named <owner>__*, the version tables included, sorted.
     *
     * @return list<string>
     */
    private static function tablesOf(string $owner): array
    {
        $connection = self::connection();
        // The filter of the application hides the version tables.
        $connection->getConfiguration()->setSchemaAssetsFilter(static fn(): bool => true);
        $names = [];
        foreach ($connection->createSchemaManager()->introspectTables() as $table) {
            $name = strtolower($table->getName());
            if (str_starts_with($name, $owner . '__')) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    /**
     * The keys of the rows the core keeps under a key, sorted.
     *
     * @return array<string, list<string>> table => keys
     */
    private static function keys(): array
    {
        $connection = self::connection();
        $keys = [];
        foreach (self::KEYED as $table => $column) {
            $column = $connection->quoteSingleIdentifier($column);
            $values = array_map(strval(...), $connection->fetchFirstColumn(sprintf('SELECT %s FROM %s ORDER BY %s', $column, $table, $column)));
            sort($values);
            $keys[$table] = $values;
        }

        return $keys;
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private static function ownedBy(string $id, array $keys): array
    {
        return array_values(array_filter($keys, static fn(string $key): bool => str_starts_with($key, $id . '.')));
    }

    /** @return list<int> */
    private static function fileIds(): array
    {
        return array_map(intval(...), self::connection()->fetchFirstColumn('SELECT id FROM core__file ORDER BY id'));
    }

    private static function contentOf(StoredFile $file): string
    {
        return self::dataDir() . '/files/' . $file->getOwner() . '/' . $file->getStoredName();
    }

    /** @return list<string> */
    private static function folderNames(string $parent): array
    {
        $names = is_dir($parent) ? array_values(array_diff((array) scandir($parent), ['.', '..'])) : [];
        sort($names);

        return array_map(strval(...), $names);
    }
}
