<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleDependencyException;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class ModuleManagerTest extends ModuleTestCase
{
    private const string BROKEN_SERVICES = <<<'YAML'
        services:
            shaky.service:
                class: stdClass
                public: true
                properties: { missing: '@fixture.not_there' }
        YAML;

    /** Services of a new version of a running module that cannot start, with a fault of its own. */
    private const string GAMMA_BROKEN_SERVICES = <<<'YAML'
        services:
            gamma.service:
                class: stdClass
                public: true
                properties: { missing: '@fixture.gamma_gone' }
        YAML;

    #[Test]
    public function MOD_03_RequiredModulesAreEnforced(): void
    {
        $state = self::install(on: [], off: ['alpha', 'beta']);
        $refusal = self::refusal(static fn() => self::manager()->enable('beta'));
        self::assertStringContainsStringIgnoringCase('alpha', $refusal->getMessage());
        self::assertEquals($state, self::readState());

        $state = self::install(on: ['alpha', 'beta']);
        $refusal = self::refusal(static fn() => self::manager()->disable('alpha'));
        self::assertStringContainsStringIgnoringCase('beta', $refusal->getMessage());
        self::assertEquals($state, self::readState());

        // A required module that is on but does not run (here: its package is missing) does not count.
        $state = self::install(on: ['alpha'], off: ['beta']);
        $state = $state->with($state->modules['alpha']->asMissing(true));
        self::writeState($state);
        $refusal = self::refusal(static fn() => self::manager()->enable('beta'));
        self::assertStringContainsStringIgnoringCase('alpha', $refusal->getMessage());
        self::assertEquals($state, self::readState());
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_05_BrokenModuleIsMarkedFaulty(): void
    {
        $state = self::install(on: ['alpha']);
        $shaky = self::writePackage('shaky', ['config/services.yaml' => self::BROKEN_SERVICES]);
        self::writeState($state->with(self::entry($shaky, false)));

        $status = self::manager()->enable('shaky');
        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString('fixture.not_there', (string) $status->message);
        $state = self::readState();
        self::assertFalse($state->modules['shaky']->enabled);
        self::assertStringContainsString('fixture.not_there', (string) $state->modules['shaky']->faulty);
        self::assertEquals(self::entry('alpha'), $state->modules['alpha']);

        // The repaired version is registered, the fault stays until the module is switched on.
        (new Filesystem())->dumpFile($shaky->path . '/config/services.yaml', "services: ~\n");
        $repaired = self::entry(InstalledModule::fromFolder($shaky->path), false);
        self::writeState($state->with($repaired->asFaulty((string) $state->modules['shaky']->faulty)));

        $status = self::manager()->enable('shaky');
        self::assertSame(ModuleCondition::On, $status->condition, (string) $status->message);
        $state = self::readState();
        self::assertTrue($state->modules['shaky']->enabled);
        self::assertNull($state->modules['shaky']->faulty);
        self::assertTrue($state->modules['alpha']->enabled);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_05_WaitingBrokenFolderDoesNotBreakTheRest(): void
    {
        $state = self::install(on: ['alpha']);
        $steady = self::moduleWithPage('steady');
        $gamma = self::moduleWithPage('gamma');
        $shaky = self::writePackage('shaky', ['config/services.yaml' => self::BROKEN_SERVICES]);
        self::writeState($state->with(self::storedEntry($steady, 'steady'))->with(self::storedEntry($gamma, 'gamma'))->with(self::entry($shaky, false)));
        // The running module's folder now holds a new version that cannot start, and waits to be taken over.
        self::newModuleVersion($gamma, '2.0.0', ['config/services.yaml' => self::GAMMA_BROKEN_SERVICES]);
        (new Filesystem())->dumpFile(self::takeOverQueue(), json_encode(['gamma'], JSON_THROW_ON_ERROR));
        $admin = AdminFixture::create(self::createClient());

        $status = self::manager()->disable('steady');
        self::assertSame(ModuleCondition::Off, $status->condition, (string) $status->message);
        self::assertFalse(self::readState()->modules['steady']->enabled);
        self::assertRunsAfterSwitch($admin, 'switching steady off');

        $status = self::manager()->enable('shaky');
        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString('fixture.not_there', (string) $status->message);
        self::assertStringNotContainsString('fixture.gamma_gone', (string) $status->message, 'The fault of the waiting folder is blamed on the switched-on module.');
        $state = self::readState();
        self::assertFalse($state->modules['shaky']->enabled);
        self::assertStringContainsString('fixture.not_there', (string) $state->modules['shaky']->faulty);
        self::assertStringNotContainsString('fixture.gamma_gone', (string) $state->modules['shaky']->faulty);
        self::assertTrue($state->modules['gamma']->enabled);
        self::assertTrue($state->modules['alpha']->enabled);
        self::assertRunsAfterSwitch($admin, 'the failed switch-on of shaky');
    }

    /** @param callable(): mixed $switch */
    private static function refusal(callable $switch): ModuleDependencyException
    {
        try {
            $switch();
        } catch (ModuleDependencyException $refusal) {
            return $refusal;
        }

        self::fail('The switch was not refused.');
    }

    /**
     * The next start uses a cache directory that the switch checked and warmed, and its pages answer.
     */
    private static function assertRunsAfterSwitch(Admin $admin, string $switch): void
    {
        self::ensureKernelShutdown();
        clearstatcache();
        $cacheDir = self::createKernel()->getCacheDir();
        self::assertNotSame([], glob($cacheDir . '/*Container.php') ?: [], sprintf('After %s, the cache directory the next start uses was not checked and warmed.', $switch));

        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
        self::ensureKernelShutdown();
    }

    /** The manager of an application started with the current modules.json. */
    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }
}
