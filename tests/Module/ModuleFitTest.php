<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpdater;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Version;

/** Whether a module fits the version of the application. */
final class ModuleFitTest extends ModuleTestCase
{
    /** Versions from before the first one of the application: no version to come fits them. */
    private const string OTHER_VERSIONS = '0.0.*';

    /** Marks a module without the entry extra.vereinshafen.sources. */
    private const string NO_SOURCES = 'none';

    private const string NOTHING_STATED = 'The module does not state which versions of Vereinshafen it fits (extra.vereinshafen.requires-core in its composer.json).';

    /** @return iterable<string, array{mixed, string, string|null, 3?: bool}> what the module states, the version of the application, the reason (null: it fits), whether it is a core module */
    public static function statements(): iterable
    {
        yield 'fits the development version' => ['^0.1', '0.1.0-dev', null];
        yield 'fits the release' => ['^0.1', '0.1.0', null];
        yield 'application too new' => ['^0.1', '0.2.0', 'The module fits Vereinshafen ^0.1, this is 0.2.0.'];
        yield 'application too old' => ['^0.2', '0.1.0-dev', 'The module fits Vereinshafen ^0.2, this is 0.1.0-dev.'];
        yield 'nothing stated' => [null, '0.1.0', self::NOTHING_STATED];
        yield 'blank' => [' ', '0.1.0', 'The versions of Vereinshafen the module states (" ") are not a version constraint.'];
        yield 'not a constraint' => ['abc', '0.1.0', 'The versions of Vereinshafen the module states ("abc") are not a version constraint.'];
        yield 'a number' => [0.1, '0.1.0', 'The versions of Vereinshafen the module states (0.1) are not a version constraint.'];
        yield 'core module without a statement' => [null, '0.1.0', null, true];
    }

    #[Test]
    #[DataProvider('statements')]
    public function MOD_15_StatedVersionsAreCompared(mixed $stated, string $version, ?string $reason, bool $delivered = false): void
    {
        $module = self::writePackage('gamma', delivered: $delivered, requiresCore: $stated);

        self::assertSame($reason, $module->misfit($version));
    }

    /** @return iterable<string, array{string|null}> */
    public static function unfit(): iterable
    {
        yield 'another version' => [self::OTHER_VERSIONS];
        yield 'nothing stated' => [null];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('unfit')]
    public function MOD_15_CannotBeSwitchedOn(?string $stated): void
    {
        $reason = $stated === null ? self::NOTHING_STATED : self::otherVersionsReason();
        $client = self::createClient();
        AdminFixture::logIn($client);
        self::packageWithTable('gamma', $stated);

        $module = self::gamma($client);
        self::assertStringContainsString('Fehlerhaft', $module->text());
        self::assertStringContainsString($reason, $module->text());

        self::useSwitch($client, $module);

        $module = self::gamma($client);
        self::assertNull($module->filter('input[type="checkbox"]')->attr('checked'));
        self::assertStringContainsString($reason, $module->text());
        $entry = self::readState()->modules['gamma'];
        self::assertFalse($entry->enabled);
        self::assertSame($reason, $entry->faulty);
        self::assertFalse(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), 'The refused module was migrated.');
    }

    #[Test]
    public function MOD_15_ReasonWithoutReadableManifest(): void
    {
        $module = self::writePackage('gamma', requiresCore: self::OTHER_VERSIONS);
        $separator = (int) strrpos($module->manifest, '\\');
        $class = substr($module->manifest, $separator + 1);
        (new Filesystem())->dumpFile(sprintf('%s/src/%s.php', $module->path, $class), sprintf(
            "<?php\n\nnamespace %s;\n\nfinal class %s extends \\Vereinshafen\\Core\\Module\\OnlyInAnotherVersion\n{\n}\n",
            substr($module->manifest, 0, $separator),
            $class
        ));
        $client = self::createClient();
        AdminFixture::logIn($client);

        $text = $client->request('GET', '/system/modules')->filter('body')->text();

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(self::otherVersionsReason(), $text);
        self::assertStringNotContainsString('OnlyInAnotherVersion', $text);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_15_UpdateSwitchesOff(): void
    {
        $unfit = self::packageWithTable('gamma', self::OTHER_VERSIONS);
        $fitting = self::packageWithTable('delta', '*');
        // Both run and were seen as they are, as after being switched on through the page.
        self::writeState((new ModuleState(seen: [$unfit->package => $unfit->fingerprint(), $fitting->package => $fitting->fingerprint()]))->with(self::entry($unfit))->with(self::entry($fitting)));

        // As the command does it: in an application without modules.
        self::bootKernel(['withoutModules' => true]);
        $updater = self::getContainer()->get(ModuleUpdater::class);
        self::assertInstanceOf(ModuleUpdater::class, $updater);
        $updater->update();

        $modules = self::readState()->modules;
        self::assertFalse($modules['gamma']->enabled);
        self::assertSame(self::otherVersionsReason(), $modules['gamma']->faulty);
        self::assertTrue($modules['delta']->enabled, (string) $modules['delta']->faulty);
        self::assertNull($modules['delta']->faulty);
        $schemaManager = self::connection()->createSchemaManager();
        self::assertTrue($schemaManager->tablesExist(['delta__item']), 'The fitting module was not migrated.');
        self::assertFalse($schemaManager->tablesExist(['gamma__item']), 'The module that does not fit was migrated.');
    }

    /** Switching on starts the check of the module in a process of its own. */
    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_15_FittingVersionReplacesIt(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);
        $package = self::writePackage('gamma', requiresCore: self::OTHER_VERSIONS);
        self::assertStringContainsString(self::otherVersionsReason(), self::gamma($client)->text());

        $composer = $package->path . '/composer.json';
        (new Filesystem())->dumpFile($composer, str_replace(self::OTHER_VERSIONS, '*', (string) file_get_contents($composer)));

        $module = self::gamma($client);
        self::assertStringNotContainsString('Fehlerhaft', $module->text());
        self::assertStringNotContainsString(self::otherVersionsReason(), $module->text());

        self::useSwitch($client, $module);

        $entry = self::readState()->modules['gamma'];
        self::assertTrue($entry->enabled, (string) $entry->faulty);
        self::assertNull($entry->faulty);
    }

    /** @return iterable<string, array{mixed, list<string>}> the entry extra.vereinshafen.sources (NO_SOURCES: none), what the reason names ([]: it fits) */
    public static function sourceEntries(): iterable
    {
        yield 'unknown key' => [['video' => ['https://video.example.org']], ['extra.vereinshafen.sources', 'video']];
        yield 'value no list' => [['script' => 'https://cdn.example.org'], ['extra.vereinshafen.sources', 'script', 'https://cdn.example.org']];
        yield 'origin with a path' => [['script' => ['https://cdn.example.org/lib']], ['extra.vereinshafen.sources', 'script', 'https://cdn.example.org/lib']];
        yield 'wildcard host' => [['image' => ['https://*.example.org']], ['extra.vereinshafen.sources', 'image', 'https://*.example.org']];
        yield 'keyword self' => [['style' => ["'self'"]], ['extra.vereinshafen.sources', 'style', "'self'"]];
        yield 'http origin' => [['connect' => ['http://data.example.org']], ['extra.vereinshafen.sources', 'connect', 'http://data.example.org']];
        yield 'entry no object' => ['https://cdn.example.org', ['extra.vereinshafen.sources']];
        yield 'usable entry' => [['script' => ['https://cdn.example.org'], 'frame' => ['https://maps.example.org:8443']], []];
        yield 'no entry' => [self::NO_SOURCES, []];
    }

    /** @param list<string> $named */
    #[Test]
    #[DataProvider('sourceEntries')]
    public function MOD_29_UnusableSourcesAreAReason(mixed $sources, array $named): void
    {
        $module = self::writePackage('gamma');
        if ($sources !== self::NO_SOURCES) {
            $composer = $module->path . '/composer.json';
            $manifest = json_decode((string) file_get_contents($composer), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest);
            $manifest['extra']['vereinshafen']['sources'] = $sources;
            (new Filesystem())->dumpFile($composer, json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $module = InstalledModule::fromFolder($module->path);
        }

        $reason = $module->misfit(Version::CURRENT);

        if ($named === []) {
            self::assertNull($reason);

            return;
        }
        self::assertNotNull($reason, 'The unusable entry is no reason.');
        foreach ($named as $part) {
            self::assertStringContainsString($part, $reason);
        }
    }

    private static function otherVersionsReason(): string
    {
        return sprintf('The module fits Vereinshafen %s, this is %s.', self::OTHER_VERSIONS, Version::CURRENT);
    }

    /** Opens the module page and returns what it shows of the module "gamma". */
    private static function gamma(KernelBrowser $client): Crawler
    {
        // A request does not know what an earlier one saw of the files.
        clearstatcache();
        $module = $client->request('GET', '/system/modules')->filter('[data-module="gamma"]');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $module, 'The page does not show the module once.');

        return $module;
    }

    /** Switches the module on with its form, as it stands on the page. */
    private static function useSwitch(KernelBrowser $client, Crawler $module): void
    {
        self::assertNull($module->filter('input[type="checkbox"]')->attr('checked'), 'The module is on already.');
        $client->submit($module->filter('form')->form());
        self::assertResponseRedirects('/system/modules');
    }

    /** A module with one migration, which creates the table <id>__item. */
    private static function packageWithTable(string $id, ?string $requiresCore): InstalledModule
    {
        $module = self::writePackage($id, requiresCore: $requiresCore);
        $migration = <<<'PHP'
            <?php

            namespace %s\Migrations;

            final class Version20261219000000 extends \Vereinshafen\Core\Schema\AbstractOwnedMigration
            {
                public function up(\Doctrine\DBAL\Schema\Schema $schema): void
                {
                    $this->ensureTable($schema, '%s__item', function ($table): void {
                        $this->ensureColumn($table, 'id', \Doctrine\DBAL\Types\Types::INTEGER);
                    });
                }
            }

            PHP;
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
        (new Filesystem())->dumpFile($module->path . '/migrations/Version20261219000000.php', sprintf($migration, $namespace, $id));

        return InstalledModule::fromFolder($module->path);
    }
}
