<?php

namespace Vereinshafen\Tests\Settings;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Tests\ModulesDirectory;

final class SettingsPageTest extends WebTestCase
{
    use ModulesDirectory;

    public function testUI_23_OneCardPerSubjectCoreFirst(): void
    {
        $crawler = self::clientWithModule()->request('GET', '/settings');

        self::assertSame(['Mail', 'Testmodul'], $crawler->filter('.card h2')->extract(['_text']));
        foreach (['mail', 'fixture'] as $card) {
            self::assertCount(1, $crawler->filter('form[name="' . $card . '"] button'));
        }
    }

    public function testMOD_30_CardOfModuleSaved(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')->filter('form[name="fixture"]')->form();

        $client->submit($form, ['fixture[greeting]' => 'Moin']);

        self::assertResponseRedirects('/settings');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Die Einstellungen sind gespeichert.');
        self::assertInputValueSame('fixture[greeting]', 'Moin');
        $settings = self::getContainer()->get(Settings::class);
        self::assertSame('Moin', $settings->get('fixture.greeting'));
        self::assertNull($settings->get('app.mail.host'), 'The card of the mail settings was saved as well.');
    }

    public function testUI_23_RefusedInputKeepsPage(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')->filter('form[name="fixture"]')->form();

        $crawler = $client->submit($form, ['fixture[greeting]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.alert-danger', 'Die Einstellungen wurden nicht gespeichert.');
        self::assertSame(
            ['Gib eine Begrüßung ein.'],
            $crawler->filter('.invalid-feedback')->each(static fn ($feedback): string => $feedback->text())
        );
        self::assertSelectorExists('form[name="fixture"] .invalid-feedback');
        self::assertSelectorExists('form[name="mail"]');
        self::assertNull(self::getContainer()->get(Settings::class)->get('fixture.greeting'));
    }

    public function testUI_23_RequestFromAnotherSite(): void
    {
        $client = self::clientWithModule();
        $form = $client->request('GET', '/settings')->filter('form[name="fixture"]')->form();
        $client->restart();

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
     * A client with the fixture module enabled, the migrations run and no setting stored. It sends the
     * origin of the page, as a browser does with a form.
     */
    private static function clientWithModule(): KernelBrowser
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $client->request('GET', '/settings');
        self::assertResponseIsSuccessful();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();

        return $client;
    }
}
