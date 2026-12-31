<?php

namespace Vereinshafen\Tests\Settings;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Module\PendingMigrationRunner;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Tests\ModulesDirectory;

final class SettingsTest extends KernelTestCase
{
    use ModulesDirectory;

    public function testMOD_29_ModuleKeepsItsSetting(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        self::emptySettingTable();

        $written = self::runGreeting(['value' => 'Moin']);
        self::ensureKernelShutdown();
        $read = self::runGreeting([]);

        self::assertSame(0, $written->getStatusCode(), $written->getDisplay());
        self::assertSame(0, $read->getStatusCode(), $read->getDisplay());
        self::assertSame('Moin', trim($read->getDisplay()));
    }

    public function testMOD_29_UnsetNameAndReplacedValue(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        self::emptySettingTable();
        $settings = self::getContainer()->get(Settings::class);

        self::assertNull($settings->get('fixture.greeting'));
        $settings->set('fixture.greeting', 'Moin');
        $settings->set('fixture.greeting', 'Ahoi');
        self::ensureKernelShutdown();
        self::bootKernel();

        self::assertSame('Ahoi', self::getContainer()->get(Settings::class)->get('fixture.greeting'));
    }

    private static function emptySettingTable(): void
    {
        self::bootKernel();
        self::getContainer()->get(PendingMigrationRunner::class)->run();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();
    }

    /**
     * @param array<string, string> $input
     */
    private static function runGreeting(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('fixture:greeting'));
        $tester->execute($input);

        return $tester;
    }
}
