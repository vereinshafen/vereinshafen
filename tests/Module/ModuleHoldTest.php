<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * A running module whose folder no longer holds the version that was taken over does not run.
 *
 * The request that finds it held starts its take-over; each test waits for that run to end, so that it does not
 * outlive the test.
 */
final class ModuleHoldTest extends ModuleTestCase
{
    #[Test]
    public function MOD_20_OtherVersionIsHeld(): void
    {
        $gamma = self::runningBesideOthers();
        // Only the code reports the new version; composer.json still names the one taken over.
        self::newModuleVersion($gamma, '2.0.0', codeOnly: true);

        $client = self::adminClient();
        $kernel = $client->getKernel();
        self::assertInstanceOf(Kernel::class, $kernel);
        self::assertSame(['gamma'], $kernel->heldModules());

        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(404);
        self::assertPagesAnswer($client);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsStringIgnoringCase('übernommen', (string) $client->getResponse()->getContent(), 'The visitor is told about the take-over.');

        self::waitForTakeOverEnd();
    }

    /** @return iterable<string, array{callable(InstalledModule): void}> what happens to the folder of the running module */
    public static function unloadable(): iterable
    {
        yield 'folder gone' => [static function (InstalledModule $module): void {
            (new Filesystem())->remove($module->path);
        }];
        yield 'manifest class missing' => [static function (InstalledModule $module): void {
            (new Filesystem())->remove(self::manifestFileOf($module));
        }];
        yield 'manifest file cut off' => [static function (InstalledModule $module): void {
            $file = self::manifestFileOf($module);
            $content = (string) file_get_contents($file);
            file_put_contents($file, substr($content, 0, intdiv(strlen($content), 2)));
        }];
        yield 'other version in composer.json' => [static function (InstalledModule $module): void {
            $file = $module->path . '/composer.json';
            /** @var array<string, mixed> $composer */
            $composer = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            file_put_contents($file, json_encode(['version' => '2.0.0'] + $composer, JSON_THROW_ON_ERROR));
        }];
    }

    /** @param callable(InstalledModule): void $change */
    #[Test]
    #[DataProvider('unloadable')]
    public function MOD_20_UnloadableModuleIsHeld(callable $change): void
    {
        $gamma = self::runningBesideOthers();
        $change($gamma);
        clearstatcache();

        $client = self::adminClient();
        $kernel = $client->getKernel();
        self::assertInstanceOf(Kernel::class, $kernel);
        self::assertSame(['gamma'], $kernel->heldModules());

        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(404);
        self::assertPagesAnswer($client);

        self::waitForTakeOverEnd();
    }

    /** Alpha and the module steady run beside the module gamma, taken over in version 1.0.0; returns gamma. */
    private static function runningBesideOthers(): InstalledModule
    {
        $state = self::install(on: ['alpha']);
        $steady = self::moduleWithPage('steady');
        $gamma = self::moduleWithPage('gamma');
        self::writeState($state->with(self::storedEntry($steady, 'steady'))->with(self::storedEntry($gamma, 'gamma')));

        return $gamma;
    }

    /** The core and the modules that were not changed answer as before. */
    private static function assertPagesAnswer(KernelBrowser $client): void
    {
        $client->request('GET', '/steady');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('steady 1.0.0', $client->getResponse()->getContent());
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
    }

    /** A new client of an application started with modules.json as it is now, logged in as the administrator. */
    private static function adminClient(): KernelBrowser
    {
        self::ensureKernelShutdown();
        clearstatcache();
        $client = self::createClient();
        AdminFixture::logIn($client);

        return $client;
    }
}
