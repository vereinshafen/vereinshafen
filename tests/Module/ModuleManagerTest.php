<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleDependencyException;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Tests\Support\FolderModuleSource;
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
        $repaired = self::entry(FolderModuleSource::read($shaky->path), false);
        self::writeState($state->with($repaired->asFaulty((string) $state->modules['shaky']->faulty)));

        $status = self::manager()->enable('shaky');
        self::assertSame(ModuleCondition::On, $status->condition, (string) $status->message);
        $state = self::readState();
        self::assertTrue($state->modules['shaky']->enabled);
        self::assertNull($state->modules['shaky']->faulty);
        self::assertTrue($state->modules['alpha']->enabled);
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

    /** The manager of an application started with the current modules.json. */
    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }
}
