<?php

namespace Vereinshafen\Core\Tests\Install;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Version;
use Vereinshafen\Fixture\Alpha\AlphaBundle;
use Vereinshafen\Members\MembersBundle;

/** The emergency files in <data dir>/emergency/, seen by a request through the front controller. */
final class EmergencyTest extends ModuleTestCase
{
    #[Test]
    public function HOST_08_SafeModeFile(): void
    {
        self::install(on: ['alpha']);
        $this->installed();
        (new Filesystem())->dumpFile(self::dataDir() . '/emergency/safe-mode', '');

        $classes = $this->request()['classes'];
        self::assertContains(MembersBundle::class, $classes, 'A core module does not run in safe mode.');
        self::assertNotContains(AlphaBundle::class, $classes, 'The copied module runs although safe-mode exists.');

        unlink(self::dataDir() . '/emergency/safe-mode');

        self::assertContains(AlphaBundle::class, $this->request()['classes'], 'The copied module does not run after safe-mode was removed.');
    }

    #[Test]
    public function HOST_08_DisableModuleFile(): void
    {
        // beta requires alpha; members is a core module.
        $state = self::install(on: ['alpha', 'beta', 'members']);
        $gamma = self::writePackage('gamma');
        self::writeState($state->with(self::entry($gamma)));
        $this->installed();
        (new Filesystem())->dumpFile(self::dataDir() . '/emergency/disable-module', "alpha\nunknown_module\n\nmembers\n");

        $this->request();

        $modules = self::readState()->modules;
        self::assertFalse($modules['alpha']->enabled, 'The listed module is still on.');
        self::assertFalse($modules['beta']->enabled, 'The module requiring the listed one is still on.');
        self::assertTrue($modules['gamma']->enabled, 'A module that was not listed was switched off.');
        self::assertTrue($modules['members']->enabled, 'A core module was switched off.');
        self::assertArrayNotHasKey('unknown_module', $modules);
        self::assertFileDoesNotExist(self::dataDir() . '/emergency/disable-module');
    }

    /** installed.json of an installation that is up to date, so the request goes to the application. */
    private function installed(): void
    {
        file_put_contents(self::dataDir() . '/installed.json', json_encode(['version' => Version::CURRENT]));
    }

    /** @return array{status: int|false, body: string, classes: list<string>} */
    private function request(): array
    {
        return FrontDoorTest::frontController('/login', ['APP_ENV' => 'test', 'VEREINSHAFEN_DATA_DIR' => self::dataDir()]);
    }
}
