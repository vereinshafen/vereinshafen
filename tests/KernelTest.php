<?php

namespace Vereinshafen\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\Module\ModuleReaderTest;

final class KernelTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_27_BrokenFolderDoesNotStopApplication(): void
    {
        foreach (ModuleReaderTest::brokenFolders() as $name => [$writeBrokenFolder]) {
            $writeBrokenFolder(self::modulesDirectory() . '/' . str_replace(' ', '-', $name));
        }
        self::copyModule('fixture-v1');
        self::enableModules('broken', 'fixture');
        $client = self::administratorClient();

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);
    }

    public function testMOD_05_EnabledModuleThatDoesNotFitIsNotLoaded(): void
    {
        self::copyModule('fixture-v1');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['require'] = ['vereinshafen/vereinshafen' => '^1.0'];

            return $composerJson;
        });
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(404);
    }
}
