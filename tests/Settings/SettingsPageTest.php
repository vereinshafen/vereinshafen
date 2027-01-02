<?php

namespace Vereinshafen\Tests\Settings;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Repository\UserRepository;

final class SettingsPageTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testUI_23_OneCardPerSubjectCoreFirst(): void
    {
        $crawler = self::clientWithModule()->request('GET', '/settings');

        self::assertSame(['Verein', 'Testmodul'], $crawler->filter('.card h2')->extract(['_text']));
        foreach (['club', 'fixture'] as $card) {
            self::assertCount(1, $crawler->filter('form[name="' . $card . '"] button'));
        }
    }

    public function testUI_26_CardsByPriority(): void
    {
        self::copyModule('fixture-v1');
        self::copyModule('priority', 'priority');
        self::enableModules('fixture', 'priority');

        $crawler = self::administratorClient()->request('GET', '/settings');

        self::assertResponseIsSuccessful();
        $titles = $crawler->filter('.card h2')->extract(['_text']);
        self::assertSame(['Verein', 'Vorrangmodul', 'Testmodul'], $titles);
    }

    public function testUI_24_ClubNameInBar(): void
    {
        $client = self::administratorClient();
        $form = $client->request('GET', '/settings')
            ->filter('form[name="club"]')
            ->selectButton('Speichern')
            ->form();

        $client->submit($form, ['club[name]' => 'Segelverein am See']);

        self::assertResponseRedirects('/settings');
        $client->followRedirect();
        self::assertSelectorTextContains('header', 'Segelverein am See');
    }

    public function testMOD_30_CardOfModuleSaved(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')
            ->filter('form[name="fixture"]')
            ->selectButton('Speichern')
            ->form();

        $client->submit($form, ['fixture[greeting]' => 'Moin']);

        self::assertResponseRedirects('/settings');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Die Einstellungen sind gespeichert.');
        self::assertInputValueSame('fixture[greeting]', 'Moin');
        self::assertSame('Moin', self::getContainer()->get(Settings::class)->get('fixture.greeting'));
    }

    public function testUI_23_RefusedInputKeepsPage(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')
            ->filter('form[name="fixture"]')
            ->selectButton('Speichern')
            ->form();

        $crawler = $client->submit($form, ['fixture[greeting]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['Gib eine Begrüßung ein.'],
            $crawler->filter('.invalid-feedback')->each(static fn ($feedback): string => $feedback->text())
        );
        self::assertSelectorExists('form[name="fixture"] .invalid-feedback');
        self::assertSelectorExists('form[name="club"]');
        self::assertNull(self::getContainer()->get(Settings::class)->get('fixture.greeting'));
    }

    public function testUI_13_OnlyRefusedCardShowsMessage(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')
            ->filter('form[name="fixture"]')
            ->selectButton('Speichern')
            ->form();

        $crawler = $client->submit($form, ['fixture[greeting]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['Das hat nicht geklappt. Bitte prüfe die markierten Felder.'],
            $crawler->filter('form[name="fixture"] .alert-danger')->each(static fn ($alert): string => $alert->text())
        );
        self::assertCount(0, $crawler->filter('form[name="club"] .alert'));
        self::assertCount(1, $crawler->filter('.alert'), 'A message stands outside the refused card.');
    }

    public function testUI_23_RequestFromAnotherSite(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')
            ->filter('form[name="fixture"]')
            ->selectButton('Speichern')
            ->form();
        $client->restart();
        $administrator = self::getContainer()->get(UserRepository::class)->administrator();
        assert($administrator !== null);
        $client->loginUser($administrator);

        $client->submit($form, ['fixture[greeting]' => 'Moin'], ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(Settings::class)->get('fixture.greeting'));
    }

    public function testMOD_31_PageOfModuleUnderSettings(): void
    {
        $client = self::clientWithModule();
        $client->request('GET', '/settings');

        $client->clickLink('Testeinstellungen');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Testeinstellungen');
    }

    /**
     * A client with the fixture module enabled, the migrations run and no setting stored, logged in as the
     * administrator.
     */
    private static function clientWithModule(): KernelBrowser
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();
        $client->request('GET', '/settings');
        self::assertResponseIsSuccessful();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();

        return $client;
    }
}
