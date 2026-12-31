<?php

namespace Vereinshafen\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Tests\ModulesDirectory;

final class ModulePageTest extends WebTestCase
{
    use ModulesDirectory;

    public function testMOD_05_ModuleThatDoesNotFitCannotBeEnabled(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules();
        $client = self::client();
        // The form as the page offered it while the module still fitted.
        $enableForm = self::moduleForm($client->request('GET', '/modules'), 'enable');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['require'] = ['vereinshafen/vereinshafen' => '^1.0'];

            return $composerJson;
        });

        $client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[role="switch"]:disabled:not(:checked)');
        $unfit = new ModuleReader(self::modulesDirectory())->modules()[0]->unfit;
        self::assertNotNull($unfit);
        self::assertSelectorTextContains('table', $unfit->trans(self::translator(), 'de'));

        $client->submit($enableForm);
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');
        self::assertSame([], self::enabledIds());
    }

    public function testMOD_05_EnabledModuleThatDoesNotFitStaysInEnabledJson(): void
    {
        self::copyModule('fixture-v1');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['require'] = ['vereinshafen/vereinshafen' => '^1.0'];

            return $composerJson;
        });
        self::enableModules('fixture');
        $client = self::client();

        $client->request('GET', '/modules');

        self::assertSelectorExists('input[role="switch"]:disabled:not(:checked)');
        self::assertSame(['fixture'], self::enabledIds());

        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['require'] = ['vereinshafen/vereinshafen' => '^0.1'];

            return $composerJson;
        });
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);
    }

    public function testMOD_02_EnableAndDisable(): void
    {
        self::copyModule('fixture-v1');
        $client = self::client();
        $crawler = $client->request('GET', '/modules');
        self::assertSelectorExists('input[role="switch"][aria-label="Modul fixture"]:not(:checked)');

        $client->submit(self::moduleForm($crawler, 'enable'));
        $client->followRedirect();
        self::assertSelectorExists('input[role="switch"]:checked');
        self::assertSame(['fixture'], self::enabledIds());
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);

        $crawler = $client->request('GET', '/modules');
        $client->submit(self::moduleForm($crawler, 'disable'));
        $client->followRedirect();
        self::assertSelectorExists('input[role="switch"]:not(:checked)');
        self::assertSame([], self::enabledIds());
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function actionsAndEnabledIds(): iterable
    {
        yield 'enable' => ['enable', []];
        yield 'disable' => ['disable', ['fixture']];
    }

    /**
     * @param list<string> $enabledIds
     */
    #[DataProvider('actionsAndEnabledIds')]
    public function testMOD_02_RequestFromAnotherSite(string $action, array $enabledIds): void
    {
        self::copyModule('fixture-v1');
        self::enableModules(...$enabledIds);
        $client = self::createClient();
        $form = self::moduleForm($client->request('GET', '/modules'), $action);
        // No page before: the request carries no Referer of the page either.
        $client->restart();

        $client->submit($form, [], ['HTTP_ORIGIN' => 'https://evil.example']);

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Die Anfrage wurde abgelehnt.');
        self::assertSame($enabledIds, self::enabledIds());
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

    private static function moduleForm(Crawler $crawler, string $action): Form
    {
        return $crawler->filter('form[action="/modules/fixture/' . $action . '"]')->form();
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
