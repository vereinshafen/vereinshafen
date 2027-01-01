<?php

namespace Vereinshafen\Tests\Mail;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class MailPageTest extends WebTestCase
{
    use Mailpit;
    use LoggedIn;
    use ModulesDirectory;

    public function testMAIL_02_SwitchTurnsCheckOff(): void
    {
        $client = self::clientWithoutSettings();
        self::clearMailpit();

        $crawler = $client->request('GET', '/settings');
        $switch = $crawler->filter('input[name="mail[verifyCertificate]"]');
        self::assertNotNull($switch->attr('checked'), 'The certificate check is off although nothing is stored.');
        self::saveSettings($client, $crawler, 'kassenwart-login', 'kassenwart-passwort');
        self::sendTestMail($client, 'pruefung@example.org');

        $sentence = self::translator()->trans('mail.sent', ['%to%' => 'pruefung@example.org'], null, 'de');
        self::assertSelectorTextContains('.alert-success', $sentence);
        self::assertCount(1, self::mailsTo('pruefung@example.org'));
    }

    public function testMAIL_01_EmptyPasswordKeepsStoredOne(): void
    {
        $client = self::clientWithoutSettings();
        self::clearMailpit();
        self::saveSettings($client, $client->request('GET', '/settings'), 'kassenwart-login', 'kassenwart-passwort');

        self::saveSettings($client, $client->request('GET', '/settings'), 'kassenwart-login', '');
        self::sendTestMail($client, 'passwort@example.org');

        $mails = self::mailsTo('passwort@example.org');
        self::assertCount(1, $mails);
        self::assertSame('kassenwart-login', $mails[0]['Username']);
        self::assertSame('kassenwart-passwort', self::getContainer()->get(Mailer::class)->settings()->password);
    }

    public function testMAIL_01_TestMailInCardWithInvalidRecipient(): void
    {
        $client = self::clientWithoutSettings();
        $crawler = $client->request('GET', '/settings');
        $card = $crawler->filter('form[name="mail"]')->closest('.card');
        self::assertCount(1, $card?->filter('form[name="test_mail"]') ?? []);

        $form = $crawler->selectButton('Testmail senden')->form(['test_mail[recipient]' => 'keine Adresse']);
        $crawler = $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('form[name="mail"]');
        self::assertSelectorTextSame(
            '#test_mail_recipient.is-invalid ~ .invalid-feedback',
            'Die Testmail wurde nicht verschickt. Gib eine gültige Adresse ein.'
        );
        $outsideForms = static fn (Crawler $alert): bool => $alert->closest('form') === null;
        $atTop = $crawler->filter('.alert')->reduce($outsideForms);
        self::assertCount(0, $atTop, 'A message stands at the top of the page.');
    }

    /**
     * A client whose first request has run the migrations, with the table of the settings emptied after it.
     * It is logged in as the administrator.
     */
    private static function clientWithoutSettings(): KernelBrowser
    {
        $client = self::administratorClient();
        $client->request('GET', '/settings');
        self::assertResponseIsSuccessful();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();

        return $client;
    }

    /**
     * Saves the settings of the test mail server "mailpit" with the certificate check switched off.
     */
    private static function saveSettings(KernelBrowser $client, Crawler $crawler, string $login, string $password): void
    {
        $form = $crawler->filter('form[name="mail"]')->form([
            'mail[host]' => 'mailpit',
            'mail[port]' => '1025',
            'mail[username]' => $login,
            'mail[password]' => $password,
            'mail[sender]' => 'kasse@example.org'
        ]);
        $switch = $form['mail[verifyCertificate]'];
        self::assertInstanceOf(ChoiceFormField::class, $switch);
        $switch->untick();
        $client->submit($form);
        self::assertResponseRedirects('/settings');
        $client->followRedirect();
    }

    private static function sendTestMail(KernelBrowser $client, string $recipient): void
    {
        $crawler = $client->request('GET', '/settings');
        $client->submit($crawler->selectButton('Testmail senden')->form(['test_mail[recipient]' => $recipient]));
        self::assertResponseRedirects('/settings');
        $client->followRedirect();
    }

    private static function translator(): TranslatorInterface
    {
        return self::getContainer()->get(TranslatorInterface::class);
    }
}
