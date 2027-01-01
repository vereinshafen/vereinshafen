<?php

namespace Vereinshafen\Tests\Module;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;
use Throwable;
use Vereinshafen\Kernel;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class DisableModuleCommandTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_10_DisablesWithoutLoadingModules(): void
    {
        self::copyModule('fixture-v1');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['extra']['vereinshafen']['bundle'] = 'Vereinshafen\\Fixture\\MissingModule';

            return $composerJson;
        });
        self::enableModules('fixture');
        try {
            new Kernel('test', true, self::modulesDirectory())->handle(Request::create('/'), catch: false);
            self::fail('The application runs although the bundle class of an enabled module is missing.');
        } catch (Throwable $failure) {
            self::assertStringContainsString('MissingModule', $failure->getMessage());
        }

        $application = new Application(new Kernel('test', true, self::modulesDirectory(), false));
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'app:module:disable', 'id' => 'fixture']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Das Modul fixture ist ausgeschaltet.', $tester->getDisplay());
        self::assertSame([], json_decode((string) file_get_contents(self::modulesDirectory() . '/enabled.json')));
        self::administratorClient()->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
    }
}
