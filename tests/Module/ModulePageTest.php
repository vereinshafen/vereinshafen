<?php

namespace Vereinshafen\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class ModulePageTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_05_ModuleThatDoesNotFitCannotBeEnabled(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules();
        $client = self::administratorClient();
        // The form as the page offered it while the module still fitted.
        $enableForm = self::moduleForm($client->request('GET', '/settings/modules'), 'enable');
        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['extra']['vereinshafen']['require'] = '^1.0';

            return $composerJson;
        });

        $client->request('GET', '/settings/modules');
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
            $composerJson['extra']['vereinshafen']['require'] = '^1.0';

            return $composerJson;
        });
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/settings/modules');

        self::assertSelectorExists('input[role="switch"]:disabled:not(:checked)');
        self::assertSame(['fixture'], self::enabledIds());

        ModuleReaderTest::changeFixtureComposerJson(static function (array $composerJson): array {
            $composerJson['extra']['vereinshafen']['require'] = '^0.1';

            return $composerJson;
        });
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);
    }

    public function testMOD_37_ModuleWithoutPackagesCannotBeEnabled(): void
    {
        self::copyModule('packages', 'packages');
        self::enableModules();
        $client = self::administratorClient();
        // The form as the page offered it while the module still had its packages.
        $crawler = $client->request('GET', '/settings/modules');
        $enableForm = $crawler->filter('form[action="/settings/modules/packages/enable"]')->form();
        new Filesystem()->remove(self::modulesDirectory() . '/packages/vendor');

        $client->request('GET', '/settings/modules');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[role="switch"]:disabled:not(:checked)');
        self::assertSelectorTextContains('table', 'Dem Modul fehlen seine Pakete (Ordner „vendor“).');

        $client->submit($enableForm);
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');
        self::assertSame([], self::enabledIds());
    }

    public function testMOD_02_EnableAndDisable(): void
    {
        self::copyModule('fixture-v1');
        $client = self::administratorClient();
        $crawler = $client->request('GET', '/settings/modules');
        self::assertSelectorExists('input[role="switch"][aria-label="Modul fixture"]:not(:checked)');

        $client->submit(self::moduleForm($crawler, 'enable'));
        $client->followRedirect();
        self::assertSelectorExists('input[role="switch"]:checked');
        self::assertSame(['fixture'], self::enabledIds());
        self::assertSelectorExists('aside a[href="/fixture"]');
        $client->request('GET', '/fixture');
        self::assertResponseStatusCodeSame(200);

        $crawler = $client->request('GET', '/settings/modules');
        $client->submit(self::moduleForm($crawler, 'disable'));
        $client->followRedirect();
        self::assertSelectorExists('input[role="switch"]:not(:checked)');
        self::assertSame([], self::enabledIds());
        self::assertSelectorNotExists('aside a[href="/fixture"]');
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
        $client = self::administratorClient();
        $form = self::moduleForm($client->request('GET', '/settings/modules'), $action);
        // No page before: the request carries no Referer of the page either.
        $client->getHistory()->clear();

        $client->submit($form, [], ['HTTP_ORIGIN' => 'https://evil.example']);

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Die Anfrage wurde abgelehnt.');
        self::assertSame($enabledIds, self::enabledIds());
    }

    private static function moduleForm(Crawler $crawler, string $action): Form
    {
        return $crawler->filter('form[action="/settings/modules/fixture/' . $action . '"]')->form();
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
