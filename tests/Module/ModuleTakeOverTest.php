<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;

/** Requests of the application start the take-over of a held module themselves; it runs in a process of its own. */
#[SkipDatabaseRollback]
final class ModuleTakeOverTest extends ModuleTestCase
{
    /** Seconds a take-over may take in a process of its own. */
    private const float TAKE_OVER_SECONDS = 60.0;

    /** Seconds until a request checks a failed module again: requests do so at most every 5 seconds. */
    private const float RETRY_SECONDS = 20.0;

    #[Test]
    public function MOD_20_HeldModuleIsTakenOver(): void
    {
        $admin = self::administrator();
        $gamma = self::runningBesideSteady();
        $gamma = self::newModuleVersion($gamma, '2.0.0', self::itemMigration($gamma, 'gamma'));

        self::visit();
        $state = self::waitForState(
            static fn(ModuleState $state): bool => !is_file(self::takeOverQueue()) && $state->modules['gamma']->installedVersion === '2.0.0',
            'the new version is taken over',
            self::TAKE_OVER_SECONDS
        );

        $entry = $state->modules['gamma'];
        self::assertNull($entry->faulty, 'The take-over failed.');
        self::assertTrue($entry->enabled);
        self::assertFalse($entry->missing);
        self::assertStringStartsWith('2.0.0@', $entry->reference);
        $kernel = self::createKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        self::assertDirectoryExists($kernel->cacheDirFor($state), 'The new version was not checked.');

        $client = self::clientOf($admin);
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('gamma 2.0.0', $client->getResponse()->getContent());
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), 'The migration of the new version did not run.');
        $client->request('GET', '/steady');
        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function MOD_20_GoneFolderIsNotTakenOver(): void
    {
        self::administrator();
        $gamma = self::runningBesideSteady();
        (new Filesystem())->remove($gamma->path);

        self::visit();
        self::visit();

        self::assertFileDoesNotExist(self::takeOverQueue(), 'A take-over was queued for a folder that is not there.');
        $entry = self::readState()->modules['gamma'];
        self::assertNull($entry->faulty);
        self::assertSame([], self::administratorMails());
    }

    #[Test]
    public function MOD_21_FailedTakeOverIsRetriedAfterChange(): void
    {
        $admin = self::administrator();
        $gamma = self::halfCopied();

        // The rest of the copy arrives.
        (new Filesystem())->dumpFile($gamma->path . '/src/ModuleId.php', sprintf(
            "<?php\n\nnamespace %s;\n\nfinal class ModuleId\n{\n    public const string GAMMA = 'gamma';\n}\n",
            substr($gamma->manifest, 0, (int) strrpos($gamma->manifest, '\\'))
        ));

        $deadline = microtime(true) + self::RETRY_SECONDS + self::TAKE_OVER_SECONDS;
        while (true) {
            self::visit();
            clearstatcache();
            $entry = self::readState()->modules['gamma'];
            if ($entry->faulty === null && $entry->installedVersion === '2.0.0' && !is_file(self::takeOverQueue())) {
                break;
            }
            self::assertLessThan($deadline, microtime(true), 'The module was not taken over after its folder changed: ' . json_encode($entry));
            usleep(200_000);
        }

        self::assertTrue($entry->enabled);
        $client = self::clientOf($admin);
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('gamma 2.0.0', $client->getResponse()->getContent());
    }

    #[Test]
    public function MOD_21_UnchangedFolderIsNotRetried(): void
    {
        self::administrator();
        self::halfCopied();
        clearstatcache();
        $failed = (string) file_get_contents(self::dataDir() . '/modules.json');
        $retry = self::dataDir() . '/run/takeover-retry.json';
        $checked = is_file($retry) ? (string) file_get_contents($retry) : null;

        // Requests until one of them has checked the folder again.
        $deadline = microtime(true) + self::RETRY_SECONDS;
        do {
            self::visit();
            clearstatcache();
            self::assertFileDoesNotExist(self::takeOverQueue(), 'A request started a take-over of the unchanged folder.');
            self::assertLessThan($deadline, microtime(true), 'No request checked the failed module again.');
            usleep(200_000);
        } while (!is_file($retry) || file_get_contents($retry) === $checked);

        self::visit();
        clearstatcache();
        self::assertFileDoesNotExist(self::takeOverQueue(), 'A request started a take-over of the unchanged folder.');
        self::assertSame($failed, file_get_contents(self::dataDir() . '/modules.json'));
    }

    /** The module steady runs beside the module gamma, taken over in version 1.0.0; returns gamma. */
    private static function runningBesideSteady(): InstalledModule
    {
        $steady = self::moduleWithPage('steady');
        $gamma = self::moduleWithPage('gamma');
        self::writeState((new ModuleState())->with(self::storedEntry($steady, 'steady'))->with(self::storedEntry($gamma, 'gamma')));

        return $gamma;
    }

    /**
     * Version 2.0.0 of gamma, copied only in part: its manifest needs a class that is not there yet. A request has
     * found it and its take-over has failed; returns gamma.
     */
    private static function halfCopied(): InstalledModule
    {
        $gamma = self::runningBesideSteady();
        $manifest = self::manifestFileOf($gamma);
        $content = (string) file_get_contents($manifest);
        self::assertStringContainsString("return 'gamma';", $content);
        // The files are written after the version has been set: the copy of the manifest carries the new version too.
        $content = (string) preg_replace("~const string VERSION = '[^']*';~", "const string VERSION = '2.0.0';", $content);
        $gamma = self::newModuleVersion($gamma, '2.0.0', [
            substr($manifest, strlen($gamma->path) + 1) => str_replace("return 'gamma';", 'return ModuleId::GAMMA;', $content),
        ]);

        self::visit();
        self::waitForState(
            static fn(ModuleState $state): bool => !is_file(self::takeOverQueue()) && $state->modules['gamma']->faulty !== null,
            'the take-over of the half copied folder fails',
            self::TAKE_OVER_SECONDS
        );

        return $gamma;
    }

    /** One request of a visitor to an application started with the files as they are now. */
    private static function visit(): void
    {
        self::ensureKernelShutdown();
        clearstatcache();
        $client = self::createClient();
        $client->request('GET', '/login');
        self::assertResponseStatusCodeSame(200);
        self::ensureKernelShutdown();
    }

    private static function administrator(): Admin
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        self::ensureKernelShutdown();

        return $admin;
    }

    /** A new client, which sees the modules as they are now, logged in as the administrator. */
    private static function clientOf(Admin $admin): KernelBrowser
    {
        self::ensureKernelShutdown();
        clearstatcache();
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);

        return $client;
    }
}
