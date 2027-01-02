<?php

namespace Vereinshafen\Tests;

use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\Module\CoreOrPackage;
use Vereinshafen\Tests\Module\ModuleReaderTest;

final class KernelTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_27_BrokenFolderDoesNotStopApplication(): void
    {
        foreach (ModuleReaderTest::brokenFolders() as $name => [$writeBrokenFolder]) {
            $writeBrokenFolder(self::modulesDirectory() . '/' . str_replace(' ', '-', $name));
        }
        self::copyModule('fixture-v1');
        self::enableModules('broken', 'fixture');
        $client = self::administratorClient();

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);
    }

    public function testMOD_05_EnabledModuleThatDoesNotFitIsNotLoaded(): void
    {
        self::copyModule('fixture-v1');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['extra']['vereinshafen']['require'] = '^1.0';

            return $composerJson;
        });
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(404);
    }

    public function testMOD_19_ModuleUsesItsPackage(): void
    {
        self::copyModule('packages', 'packages');
        self::enableModules('packages');
        $client = self::administratorClient();

        $client->request('GET', '/packages');

        self::assertResponseStatusCodeSame(200);
        $page = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Grüße aus dem Paket acme/greeting', $page);
    }

    public function testMOD_19_ClassOfCoreWins(): void
    {
        self::assertFalse(class_exists(CoreOrPackage::class, false));
        self::copyModule('packages', 'packages');
        self::enableModules('packages');

        self::bootKernel();

        // The loader of the module's packages is registered; of the class both have, the core's is used.
        self::assertTrue(class_exists('Acme\\Greeting\\Greeting'));
        $file = new ReflectionClass(CoreOrPackage::class)->getFileName();
        self::assertSame(__DIR__ . '/Module/CoreOrPackage.php', $file);
        self::assertSame('core', CoreOrPackage::ORIGIN);
    }

    public function testMOD_38_ChangesInVendor(): void
    {
        self::copyModule('packages', 'packages');
        self::enableModules('packages');
        $module = self::modulesDirectory() . '/packages';
        $cacheDir = self::createKernel()->getCacheDir();

        file_put_contents($module . '/vendor/acme/greeting/src/Greeting.php', "\n", FILE_APPEND);
        self::assertSame($cacheDir, self::createKernel()->getCacheDir(), 'a file below vendor/');

        file_put_contents($module . '/vendor/composer/installed.json', "\n", FILE_APPEND);
        $afterInstall = self::createKernel()->getCacheDir();
        self::assertNotSame($cacheDir, $afterInstall, 'vendor/composer/installed.json');

        file_put_contents($module . '/assets/vendor/greeting.js', "\n", FILE_APPEND);
        self::assertNotSame($afterInstall, self::createKernel()->getCacheDir(), 'assets/vendor/');
    }
}
