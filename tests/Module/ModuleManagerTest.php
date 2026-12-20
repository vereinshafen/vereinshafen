<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleDependencyException;
use Vereinshafen\Core\Module\ModuleIntake;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleState;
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
    public function MOD_05_WaitingModuleIsNotBlamedOnAnother(): void
    {
        // A module that requires the waiting one: that one is the cause, it is not switched off to make the check pass.
        $before = self::installBesideBrokenVersion(self::writePackage('needy', requires: ['wobbly']));
        $refusal = self::refusal(static fn() => self::managerWithoutModules()->enable('needy'));
        self::assertTrue($refusal->takeOverFirst);
        self::assertSame(['Wackelmodul'], $refusal->names);
        self::assertEquals($before, self::readState());

        $before = self::installBesideBrokenVersion(self::writePackage('steady'));

        $refusal = self::refusal(static fn() => self::managerWithoutModules()->enable('steady'));
        self::assertTrue($refusal->takeOverFirst);
        self::assertSame(['Wackelmodul'], $refusal->names);
        self::assertStringContainsString('Wackelmodul', $refusal->getMessage());
        self::assertEquals($before, self::readState());

        $status = self::managerWithoutModules()->enable('wobbly');
        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString('fixture.not_there', (string) $status->message);

        $status = self::managerWithoutModules()->enable('steady');
        self::assertSame(ModuleCondition::On, $status->condition, (string) $status->message);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_05_OwnFaultIsFoundBesideAWaitingModule(): void
    {
        $services = str_replace('fixture.not_there', 'fixture.own_fault', self::BROKEN_SERVICES);
        $before = self::installBesideBrokenVersion(self::writePackage('shaky', ['config/services.yaml' => $services]));

        $status = self::managerWithoutModules()->enable('shaky');
        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString('fixture.own_fault', (string) $status->message);
        $state = self::readState();
        self::assertFalse($state->modules['shaky']->enabled);
        self::assertStringContainsString('fixture.own_fault', (string) $state->modules['shaky']->faulty);
        self::assertEquals($before->modules['wobbly'], $state->modules['wobbly']);
        self::assertSame(['wobbly'], self::intake()->waiting($state));

        // The broken module requires the waiting one, whose new folder is healthy: its own fault is found all the same.
        $before = self::installBesideBrokenVersion(self::writePackage('needy', ['config/services.yaml' => $services], ['wobbly']), "services:\n    wobbly.extra:\n        class: stdClass\n");

        $status = self::managerWithoutModules()->enable('needy');
        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString('fixture.own_fault', (string) $status->message);
        $state = self::readState();
        self::assertFalse($state->modules['needy']->enabled);
        self::assertStringContainsString('fixture.own_fault', (string) $state->modules['needy']->faulty);
        self::assertEquals($before->modules['wobbly'], $state->modules['wobbly']);
        self::assertSame(['wobbly'], self::intake()->waiting($state));
    }

    /** Registers the module, switched off, beside the running "wobbly", whose folder then gets a new version (broken, unless $services says otherwise) that waits. */
    private static function installBesideBrokenVersion(InstalledModule $module, string $services = self::BROKEN_SERVICES): ModuleState
    {
        $wobbly = self::writePackage('wobbly', ['translations/wobbly.de.yaml' => "module.name: Wackelmodul\nmodule.description: Modul eines Tests.\n"]);
        self::writeState((new ModuleState())->with(self::entry($wobbly))->with(self::entry($module, false)));
        // A change is noticed only against a folder seen before.
        self::intake()->look();
        (new Filesystem())->dumpFile($wobbly->path . '/config/services.yaml', $services);

        $state = self::intake()->look();
        self::assertSame(['wobbly'], self::intake()->waiting($state));

        return $state;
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

    private static function intake(): ModuleIntake
    {
        self::ensureKernelShutdown();
        clearstatcache();
        self::bootKernel(['withoutModules' => true]);
        $intake = self::getContainer()->get(ModuleIntake::class);
        self::assertInstanceOf(ModuleIntake::class, $intake);

        return $intake;
    }

    /** The manager as the server command has it: the broken folder of a running module does not stop its start. */
    private static function managerWithoutModules(): ModuleManager
    {
        self::ensureKernelShutdown();
        clearstatcache();
        self::bootKernel(['withoutModules' => true]);
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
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
