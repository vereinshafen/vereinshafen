<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleTakeOver;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** The take-over run, step by step in this process, of a module whose new version fails its start check. */
#[SkipDatabaseRollback]
final class ModuleTakeOverRunTest extends ModuleTestCase
{
    /** At most this many steps for one run; a run that needs more does not end. */
    private const int MAX_STEPS = 50;

    private const string BROKEN_SERVICES = <<<'YAML'
        services:
            shaky.service:
                class: stdClass
                public: true
                properties: { missing: '@fixture.not_there' }
        YAML;

    #[Test]
    public function MOD_22_FailedTakeOverIsFaulty(): void
    {
        $admin = self::administrator();
        $gamma = self::runningBesideOthers();
        self::newModuleVersion($gamma, '2.0.0', ['config/services.yaml' => self::BROKEN_SERVICES]);

        self::takeOver('gamma');

        $state = self::readState();
        $entry = $state->modules['gamma'];
        self::assertNotNull($entry->faulty, 'The module that failed its take-over is not faulty.');
        self::assertStringContainsString('fixture.not_there', $entry->faulty);
        self::assertFileDoesNotExist(self::takeOverQueue());
        foreach (['alpha', 'steady'] as $id) {
            self::assertTrue($state->modules[$id]->enabled, sprintf('The module %s was switched off.', $id));
            self::assertNull($state->modules[$id]->faulty);
        }

        $client = self::clientOf($admin);
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/steady');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $module = $page->filter('[data-module="gamma"]');
        self::assertCount(1, $module, 'The module page does not show the module once.');
        self::assertStringContainsString('fixture.not_there', $module->text(), 'The module page does not show the message.');
    }

    #[Test]
    public function MOD_22_OneMailPerVersion(): void
    {
        self::administrator();
        $gamma = self::runningBesideOthers();

        $gamma = self::newModuleVersion($gamma, '2.0.0', ['config/services.yaml' => self::BROKEN_SERVICES]);
        self::takeOver('gamma');
        $mails = self::administratorMails();
        self::assertCount(1, $mails, 'The first failure of a version did not send one mail.');
        self::assertStringContainsString('Gammamodul', $mails[0], 'The mail does not name the module.');
        self::assertStringContainsString('fixture.not_there', $mails[0], 'The mail does not name the message.');
        self::assertStringContainsString('2.0.0', $mails[0]);

        // The same version fails again, after its folder changed.
        $gamma = self::newModuleVersion($gamma, '2.0.0', ['config/services.yaml' => self::BROKEN_SERVICES . "\n# copied again\n"]);
        self::takeOver('gamma');
        self::assertNotNull(self::readState()->modules['gamma']->faulty);
        self::assertCount(1, self::administratorMails(), 'Another failure of the same version sent a mail.');

        // The new version fails as well, for a reason of its own.
        self::newModuleVersion(self::withRenamedManifest($gamma), '3.0.0', ['config/services.yaml' => str_replace('fixture.not_there', 'fixture.still_missing', self::BROKEN_SERVICES)]);
        self::takeOver('gamma');
        $mails = self::administratorMails();
        self::assertCount(2, $mails, 'The failure of a newer version did not send a new mail.');
        self::assertStringContainsString('Gammamodul', $mails[1]);
        self::assertStringContainsString('3.0.0', $mails[1]);
        self::assertStringContainsString('fixture.still_missing', $mails[1]);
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

    /**
     * The module with its manifest under a new class name: this process keeps the class of version 2.0.0 it loaded,
     * a request of an installation starts with the files as they are.
     */
    private static function withRenamedManifest(InstalledModule $module): InstalledModule
    {
        $filesystem = new Filesystem();
        $old = self::manifestFileOf($module);
        $class = substr((string) strrchr($module->manifest, '\\'), 1);
        $filesystem->dumpFile(dirname($old) . '/' . $class . 'Next.php', str_replace('class ' . $class . ' ', 'class ' . $class . 'Next ', (string) file_get_contents($old)));
        $filesystem->remove($old);
        $page = $module->path . '/src/PageController.php';
        $filesystem->dumpFile($page, str_replace($class . '::', $class . 'Next::', (string) file_get_contents($page)));
        $file = $module->path . '/composer.json';
        /** @var array{extra: array{vereinshafen: array<string, mixed>}} $composer */
        $composer = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $composer['extra']['vereinshafen']['module'] = $module->manifest . 'Next';
        $filesystem->dumpFile($file, json_encode($composer, JSON_THROW_ON_ERROR));
        clearstatcache();

        return InstalledModule::fromFolder($module->path);
    }

    /** Queues the module for its take-over and advances the run until it ends, one call per request. */
    private static function takeOver(string $id): void
    {
        self::ensureKernelShutdown();
        (new Filesystem())->dumpFile(self::takeOverQueue(), json_encode([$id], JSON_THROW_ON_ERROR));
        $config = ['DATABASE_URL' => self::databaseUrl()];
        self::ensureKernelShutdown();
        for ($steps = 0; $steps < self::MAX_STEPS; ++$steps) {
            clearstatcache();
            $progress = (ModuleTakeOver::ofApplication(dirname(__DIR__, 2), $config))->advance();
            self::assertNotSame(StepStatus::Failed, $progress->status, (string) $progress->error);
            if ($progress->status === StepStatus::Done) {
                return;
            }
        }

        self::fail(sprintf('The take-over did not end after %d steps.', self::MAX_STEPS));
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
