<?php

namespace Vereinshafen\Tests\Module;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Tests\ModulesDirectory;

final class ModulePageTest extends WebTestCase
{
    use ModulesDirectory;

    public function testMOD_05_ModuleThatDoesNotFitCannotBeSwitchedOn(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules();
        $client = self::client();
        // The form as the page offered it while the module still fitted.
        $switchOn = $client->request('GET', '/modules')->selectButton('Einschalten')->form();
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['require'] = ['vereinshafen/vereinshafen' => '^1.0'];

            return $composerJson;
        });

        $crawler = $client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->selectButton('Einschalten')->count());
        $unfit = new ModuleReader(self::modulesDirectory())->modules()[0]->unfit;
        self::assertNotNull($unfit);
        self::assertSelectorTextContains('table', $unfit->trans(self::translator(), 'de'));

        $client->submit($switchOn);
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');
        self::assertSame('[]', file_get_contents(self::modulesDirectory() . '/enabled.json'));

        // Switched on before, not loaded now: it shows the reason, is not called switched on, and can be switched off.
        self::enableModules('fixture');
        $crawler = $client->request('GET', '/modules');
        self::assertSelectorTextContains('table', $unfit->trans(self::translator(), 'de'));
        self::assertSelectorTextNotContains('table', 'Eingeschaltet');
        self::assertSame(1, $crawler->selectButton('Ausschalten')->count());
    }

    public function testMOD_02_SwitchOnAndOff(): void
    {
        self::copyModule('fixture-v1');
        $client = self::client();
        $crawler = $client->request('GET', '/modules');
        self::assertSelectorTextContains('table', 'Ausgeschaltet');

        $client->submit($crawler->selectButton('Einschalten')->form());
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('table', 'Eingeschaltet');
        self::assertSame(['fixture'], self::enabledIds());
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);

        $crawler = $client->request('GET', '/modules');
        $client->submit($crawler->selectButton('Ausschalten')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('table', 'Ausgeschaltet');
        self::assertSame([], self::enabledIds());
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(404);
    }

    public function testMOD_28_SkippedFolderNamedWithReason(): void
    {
        mkdir(self::modulesDirectory() . '/leer');
        $client = self::client();

        $crawler = $client->request('GET', '/modules');

        self::assertResponseIsSuccessful();
        $reason = new ModuleReader(self::modulesDirectory())->skippedFolders()['leer'];
        $row = $crawler->filter('tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), 'leer'));
        self::assertCount(1, $row);
        self::assertStringContainsString($reason->trans(self::translator(), 'de'), $row->text());
    }

    /**
     * A client that sends the origin of the page, as a browser does with a form.
     */
    private static function client(): KernelBrowser
    {
        $client = self::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        return $client;
    }

    private static function translator(): TranslatorInterface
    {
        return self::getContainer()->get(TranslatorInterface::class);
    }

    /**
     * @return list<string>
     */
    private static function enabledIds(): array
    {
        $enabledJson = (string) file_get_contents(self::modulesDirectory() . '/enabled.json');

        return json_decode($enabledJson, true, flags: JSON_THROW_ON_ERROR);
    }
}
