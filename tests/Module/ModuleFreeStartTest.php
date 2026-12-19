<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Module\ModuleEntry;
use Vereinshafen\Core\Module\ModuleFreeCommands;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Fixture\BrokenFatal\BrokenFatalBundle;

final class ModuleFreeStartTest extends ModuleTestCase
{
    #[Test]
    public function MOD_05_CrashingModuleIsSwitchedOff(): void
    {
        self::install(on: ['broken_fatal']);
        self::assertFalse(self::console('about')->isSuccessful(), 'The application started with the crashing module.');

        $disable = self::console('vereinshafen:module:disable', 'broken_fatal');
        self::assertTrue($disable->isSuccessful(), $disable->getOutput() . $disable->getErrorOutput());
        self::assertFalse(self::readState()->modules['broken_fatal']->enabled);

        $start = self::console('about');
        self::assertTrue($start->isSuccessful(), $start->getOutput() . $start->getErrorOutput());
    }

    #[Test]
    public function MOD_05_SwitchedOffModuleIsNotLoaded(): void
    {
        // The manifest class of this entry cannot be compiled: loading it ends PHP.
        $broken = new ModuleEntry('ghost', 'fixture/ghost', BrokenFatalBundle::class, BrokenFatalBundle::class, '1.0.0');
        self::writeState(self::install(on: ['alpha'])->with($broken));

        $list = self::console('vereinshafen:module:list');
        self::assertTrue($list->isSuccessful(), $list->getOutput() . $list->getErrorOutput());
        $disable = self::console('vereinshafen:module:disable', 'alpha');
        self::assertTrue($disable->isSuccessful(), $disable->getOutput() . $disable->getErrorOutput());
        self::assertFalse(self::readState()->modules['alpha']->enabled);
    }

    /** @return iterable<string, array{list<string>, bool}> */
    public static function commandLines(): iterable
    {
        yield 'list' => [['vereinshafen:module:list'], true];
        yield 'install' => [['vereinshafen:module:install', 'acme/module'], true];
        yield 'enable' => [['vereinshafen:module:enable', 'alpha'], true];
        yield 'disable' => [['vereinshafen:module:disable', 'alpha'], true];
        yield 'update' => [['vereinshafen:update'], true];
        yield 'global options before the name' => [['--no-debug', '-v', '--env=prod', 'vereinshafen:module:list'], true];
        yield 'global option with a separate value' => [['--env', 'prod', 'vereinshafen:module:list'], true];
        yield 'short global option with a separate value' => [['-e', 'prod', 'vereinshafen:update'], true];
        yield 'abbreviated' => [['v:m:dis', 'alpha'], true];
        yield 'abbreviated update' => [['vereins:up'], true];
        yield 'after help' => [['help', 'vereinshafen:module:enable'], true];
        yield 'abbreviated after help' => [['help', 'v:m:en'], true];
        yield 'with the help option' => [['vereinshafen:module:enable', '--help'], true];

        yield 'no command' => [[], false];
        yield 'command of the framework' => [['cache:clear'], false];
        yield 'other command of the core' => [['vereinshafen:admin:reset-password'], false];
        yield 'command of a module' => [['vereinshafen:example:notes'], false];
        yield 'other command after a global option' => [['--env', 'prod', 'about'], false];
        yield 'other command after help' => [['help', 'about'], false];
    }

    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('commandLines')]
    public function MOD_05_CommandsStartWithoutModules(array $arguments, bool $withoutModules): void
    {
        self::assertSame($withoutModules, ModuleFreeCommands::wanted(new ArgvInput(['bin/console', ...$arguments])));
    }

    #[Test]
    public function MOD_05_SafeModeLoadsNoModule(): void
    {
        self::install(on: ['broken_fatal']);
        self::assertFalse(self::console('about')->isSuccessful(), 'The application started with the crashing module.');

        self::setEnvironment('VEREINSHAFEN_SAFE_MODE', '1');
        $start = self::console('about');
        self::assertTrue($start->isSuccessful(), $start->getOutput() . $start->getErrorOutput());
        self::assertTrue(self::readState()->modules['broken_fatal']->enabled, 'Safe mode switched the module off.');
    }

    /** Runs bin/console of the product in a process of its own, with the data directory of the test. */
    private static function console(string ...$arguments): Process
    {
        $php = (new PhpExecutableFinder())->find();
        self::assertIsString($php);
        $process = new Process(
            [$php, 'bin/console', ...$arguments],
            dirname(__DIR__, 2),
            ['APP_ENV' => 'test', 'VEREINSHAFEN_DATA_DIR' => self::dataDir()],
            timeout: 30
        );
        $process->run();

        return $process;
    }
}
