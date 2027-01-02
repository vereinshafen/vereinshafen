<?php

namespace Vereinshafen\Tests\Module;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class ModuleBundleTest extends WebTestCase
{
    use LoggedIn;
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
        $client = self::administratorClient();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Fixture', 'listener');
    }

    public function testMOD_32_ServicesYamlOfModuleWins(): void
    {
        self::copyModule('fixture-v1');
        self::writeModuleFile('config/services.yaml', <<<'YAML'
            services:
                Vereinshafen\Fixture\FixtureMenu:
                    autoconfigure: false
            YAML);
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.fixture-slot', 'The other classes of the module are loaded.');
        self::assertCount(0, $crawler->filter('aside a[href="/fixture"]'));
    }

    public function testMOD_32_EntityAndModelAreNoServices(): void
    {
        self::copyModule('fixture-v1');
        foreach (['Entity', 'Model', 'Booking/Entity', 'Booking/Model', 'Booking/Extra'] as $folder) {
            $namespace = str_replace('/', '\\', $folder);
            self::writeModuleFile("src/$folder/Block.php", <<<PHP
                <?php

                namespace Vereinshafen\Fixture\\$namespace;

                use Vereinshafen\Layout\Api\PageSlotInterface;

                final class Block implements PageSlotInterface
                {
                    public function slot(): string
                    {
                        return 'dashboard';
                    }

                    public function html(): string
                    {
                        return '<p class="extra-block">$folder</p>';
                    }
                }
                PHP);
        }
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(['Booking/Extra'], $crawler->filter('.extra-block')->extract(['_text']));
    }

    private static function writeModuleFile(string $name, string $content): void
    {
        (new Filesystem())->dumpFile(self::modulesDirectory() . '/fixture/' . $name, $content);
    }
}
