<?php

namespace Vereinshafen\Tests\Module;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Tests\ModulesDirectory;

final class ModuleBundleTest extends WebTestCase
{
    use ModulesDirectory;

    public function testMOD_09_ServerCommand(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $tester = new CommandTester((new Application(self::bootKernel()))->find('fixture:ping'));

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('pong', trim($tester->getDisplay()));
    }

    public function testMOD_11_EventListenerOnCorePage(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::createClient();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Fixture', 'listener');
    }
}
