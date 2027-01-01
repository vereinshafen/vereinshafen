<?php

namespace Vereinshafen\Tests\Layout;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Tests\ModulesDirectory;

final class TranslationTest extends KernelTestCase
{
    use ModulesDirectory;

    public function testUI_01_TextsOfCoreAndModulesTranslated(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $command = (new Application(self::bootKernel()))->find('debug:translation');

        // With a domain given, the command also fails when the domain holds no message at all.
        foreach (['messages' => [], 'fixture' => ['bundle' => 'FixtureModule']] as $domain => $bundle) {
            $tester = new CommandTester($command);
            $tester->execute(['locale' => 'de', '--domain' => $domain, '--only-missing' => true] + $bundle);

            self::assertSame(0, $tester->getStatusCode(), $domain . ":\n" . $tester->getDisplay());
        }
    }
}
