<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;

/** Alpha is the core module of these tests, omega a module the operator has copied in. */
final class CoreModulesTest extends ModuleTestCase
{
    private const string BROKEN_SERVICES = "services:\n    broken:\n        class: stdClass\n        public: true\n        arguments: ['@fixture.not_there']\n";

    private const string FAILING_MIGRATION = <<<'PHP'
        <?php

        namespace %s\Migrations;

        final class Version20261219000000 extends \Vereinshafen\Core\Schema\AbstractOwnedMigration
        {
            public function up(\Doctrine\DBAL\Schema\Schema $schema): void
            {
                throw new \RuntimeException('fixture.migration_fails');
            }
        }

        PHP;

    /** @return iterable<string, array{string}> */
    public static function storedStates(): iterable
    {
        yield 'no file' => ['no file'];
        yield 'entry switched off' => ['off'];
        yield 'entry faulty' => ['faulty'];
        yield 'safe mode' => ['safe mode'];
    }

    #[Test]
    #[DataProvider('storedStates')]
    public function MOD_13_AlwaysLoaded(string $stored): void
    {
        $entry = self::entry(self::deliverAlpha(), false);
        if ($stored === 'safe mode') {
            self::writeState((new ModuleState())->with($entry)->with(self::entry(self::writePackage('omega'))));
            self::setEnvironment('VEREINSHAFEN_SAFE_MODE', '1');
        } elseif ($stored !== 'no file') {
            self::writeState((new ModuleState())->with($stored === 'faulty' ? $entry->asFaulty('Kaputt') : $entry));
        }

        self::assertSame(['alpha'], self::loaded());
        self::assertAlphaAnswers();
    }

    /** @return iterable<string, array{bool}> whether a copied module was there before the core module */
    public static function installations(): iterable
    {
        yield 'fresh installation' => [false];
        yield 'update beside a switched-off copied module' => [true];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('installations')]
    public function MOD_13_UpdateSwitchesOn(bool $besideCopy): void
    {
        if ($besideCopy) {
            self::writeState((new ModuleState())->with(self::entry(self::writePackage('omega'), false)));
        }
        self::deliverAlpha();

        [$exitCode, $output] = self::runCommand('vereinshafen:update');
        self::assertSame(0, $exitCode, $output);

        $modules = self::readState()->modules;
        self::assertArrayHasKey('alpha', $modules);
        self::assertTrue($modules['alpha']->enabled, 'The core module is stored switched off: ' . $modules['alpha']->faulty);
        self::assertNull($modules['alpha']->faulty);
        if ($besideCopy) {
            self::assertArrayHasKey('omega', $modules);
            self::assertFalse($modules['omega']->enabled, 'The update switched the copied module on.');
        }
        self::assertSame(['alpha'], self::loaded());
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['alpha__item']), 'The table of the core module is missing.');
        self::assertAlphaAnswers();
    }

    /** The core modules as delivered: the tables of mass mail refer to those of members. */
    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_13_UpdateBuildsOnRequiredCoreModules(): void
    {
        self::setPackages('mass_mail', 'members');

        [$exitCode, $output] = self::runCommand('vereinshafen:update');

        self::assertSame(0, $exitCode, $output);
        self::assertEqualsCanonicalizing(['members', 'mass_mail'], self::loaded());
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['members__member', 'mass_mail__recipient']));
    }

    /** @return iterable<string, array{string, string}> the fault and what the message has to say about it */
    public static function faults(): iterable
    {
        yield 'start check fails' => ['start check', 'fixture.not_there'];
        yield 'migration fails' => ['migration', 'fixture.migration_fails'];
        yield 'bundle class missing' => ['bundle class', 'does not exist'];
        yield 'no usable composer.json' => ['composer.json', 'composer.json'];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('faults')]
    public function MOD_13_BrokenCoreModuleStopsTheUpdate(string $fault, string $reason): void
    {
        self::writeState((new ModuleState())->with(self::entry(self::writePackage('omega'))));
        $names = self::deliverBroken($fault);
        $before = self::stateJson();

        [$exitCode, $output] = self::runCommand('vereinshafen:update');

        self::assertNotSame(0, $exitCode, 'The update went on with a broken core module: ' . $output);
        self::assertMatchesRegularExpression('#' . implode('|', array_map(preg_quote(...), $names)) . '#', $output, 'The message does not name the module.');
        self::assertStringContainsString($reason, $output);
        self::assertStringNotContainsString('steady', $output, 'The message names a healthy core module.');
        // Omega is in there, switched on and not faulty.
        self::assertSame($before, self::stateJson());
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_13_CountsAsSwitchedOn(): void
    {
        self::deliverAlpha();
        self::writeState((new ModuleState())->with(self::entry(self::writePackage('omega', requires: ['alpha']), false)));

        [$exitCode, $output] = self::runCommand('vereinshafen:module:enable', ['id' => 'omega']);

        self::assertSame(0, $exitCode, $output);
        self::assertTrue(self::readState()->modules['omega']->enabled);
        self::assertEqualsCanonicalizing(['alpha', 'omega'], self::loaded());
    }

    /** @return iterable<string, array{string, bool}> the command and how the module is stored, so that switching would change it */
    public static function switches(): iterable
    {
        yield 'disable' => ['vereinshafen:module:disable', true];
        yield 'enable' => ['vereinshafen:module:enable', false];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('switches')]
    public function MOD_17_CannotBeSwitched(string $command, bool $stored): void
    {
        self::writeState((new ModuleState())->with(self::entry(self::deliverAlpha(), $stored)));
        $before = self::stateJson();

        [$exitCode, $output] = self::runCommand($command, ['id' => 'alpha']);

        self::assertNotSame(0, $exitCode, 'The command switched a core module: ' . $output);
        self::assertStringContainsString('always on', $output);
        self::assertSame($before, self::stateJson());
        self::assertSame(['alpha'], self::loaded());
        self::assertAlphaAnswers();
    }

    #[Test]
    public function MOD_18_IsNotListed(): void
    {
        self::writeState((new ModuleState())->with(self::entry(self::deliverAlpha()))->with(self::entry(self::writePackage('omega'))));

        [$exitCode, $output] = self::runCommand('vereinshafen:module:list');
        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('omega', $output);
        self::assertStringNotContainsStringIgnoringCase('alpha', $output);

        self::ensureKernelShutdown();
        $client = self::createClient();
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter('[data-module="omega"]'), 'The page does not show the copied module.');
        self::assertCount(0, $page->filter('[data-module="alpha"]'), 'The page shows the core module.');
    }

    /** Makes the fixture alpha, with its page and table, a core module. */
    private static function deliverAlpha(): InstalledModule
    {
        $folder = self::dataDir() . '/delivered/alpha';
        (new Filesystem())->symlink(dirname(__DIR__) . '/Fixtures/modules/alpha', $folder);

        return InstalledModule::fromFolder($folder, true);
    }

    /** @return list<string> what a message may call the broken core module: id, name or package, or its folder when nothing else is known */
    private static function deliverBroken(string $fault): array
    {
        if ($fault === 'composer.json') {
            (new Filesystem())->dumpFile(self::dataDir() . '/delivered/leftover/composer.json', '{');

            return ['leftover'];
        }

        $files = ['translations/sturdy.de.yaml' => "module.name: Kernmodul\nmodule.description: Modul eines Tests.\n"];
        if ($fault === 'start check') {
            $files['config/services.yaml'] = self::BROKEN_SERVICES;
        }
        $module = self::writePackage('sturdy', $files, delivered: true);
        if ($fault === 'bundle class') {
            self::writePackage('steady', delivered: true);
            foreach (glob($module->path . '/src/*Bundle.php') ?: [] as $file) {
                unlink($file);
            }
        }
        if ($fault === 'migration') {
            $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
            (new Filesystem())->dumpFile($module->path . '/migrations/Version20261219000000.php', sprintf(self::FAILING_MIGRATION, $namespace));
        }

        return ['sturdy', 'Kernmodul', $module->package];
    }

    /**
     * Runs a command as bin/console does: in an application without modules.
     *
     * @param array<string, string> $arguments
     *
     * @return array{int, string} exit code and output, without the line breaks of message blocks
     */
    private static function runCommand(string $name, array $arguments = []): array
    {
        self::ensureKernelShutdown();
        $tester = new CommandTester((new Application(self::bootKernel(['withoutModules' => true])))->find($name));
        $exitCode = $tester->execute($arguments);

        return [$exitCode, (string) preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    /** @return list<string> ids of the modules the application runs with the current modules.json */
    private static function loaded(): array
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);

        return array_keys($kernel->modules()->loaded());
    }

    private static function assertAlphaAnswers(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        AdminFixture::logIn($client);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
    }

    private static function stateJson(): string
    {
        return (new Filesystem())->readFile(self::dataDir() . '/modules.json');
    }
}
