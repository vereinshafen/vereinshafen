<?php

namespace Vereinshafen\Tests\Mail;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Tests\ModulesDirectory;

final class MailPageTest extends WebTestCase
{
    use Mailpit;
    use ModulesDirectory;

    public function testMAIL_02_SwitchTurnsCheckOff(): void
    {
        $client = self::clientWithoutSettings();
        self::clearMailpit();

        $crawler = $client->request('GET', '/mail');
        $switch = $crawler->filter('input[name="mail_settings[verifyCertificate]"]');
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
        self::saveSettings($client, $client->request('GET', '/mail'), 'kassenwart-login', 'kassenwart-passwort');

        self::saveSettings($client, $client->request('GET', '/mail'), 'kassenwart-login', '');
        self::sendTestMail($client, 'passwort@example.org');

        $mails = self::mailsTo('passwort@example.org');
        self::assertCount(1, $mails);
        self::assertSame('kassenwart-login', $mails[0]['Username']);
        self::assertSame('kassenwart-passwort', self::getContainer()->get(Mailer::class)->settings()->password);
    }

    /**
     * A client whose first request has run the migrations, with the table of the settings emptied after it.
     * It sends the origin of the page, as a browser does with a form.
     */
    private static function clientWithoutSettings(): KernelBrowser
    {
        $client = self::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $client->request('GET', '/mail');
        self::assertResponseIsSuccessful();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();

        return $client;
    }

    /**
     * Saves the settings of the test mail server "mailpit" with the certificate check switched off.
     */
    private static function saveSettings(KernelBrowser $client, Crawler $crawler, string $login, string $password): void
    {
        $form = $crawler->selectButton('Speichern')->form([
            'mail_settings[host]' => 'mailpit',
            'mail_settings[port]' => '1025',
            'mail_settings[username]' => $login,
            'mail_settings[password]' => $password,
            'mail_settings[sender]' => 'kasse@example.org'
        ]);
        $switch = $form['mail_settings[verifyCertificate]'];
        self::assertInstanceOf(ChoiceFormField::class, $switch);
        $switch->untick();
        $client->submit($form);
        self::assertResponseRedirects('/mail');
        $client->followRedirect();
    }

    private static function sendTestMail(KernelBrowser $client, string $recipient): void
    {
        $crawler = $client->request('GET', '/mail');
        $client->submit($crawler->selectButton('Testmail senden')->form(['test_mail[recipient]' => $recipient]));
        self::assertResponseRedirects('/mail');
        $client->followRedirect();
    }

    private static function translator(): TranslatorInterface
    {
        return self::getContainer()->get(TranslatorInterface::class);
    }
}
