<?php

namespace Vereinshafen\Core\Tests\Mail;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailLimit;
use Vereinshafen\Core\Mail\MailLimitPeriod;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\RecordingTransportFactory;

final class MailSettingsPageTest extends ModuleTestCase
{
    private const string PASSWORD = 'geheimes-SMTP-Passwort';

    #[Test]
    public function MAIL_01_SettingsAndTestMail(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/mail/settings');
        self::assertResponseStatusCodeSame(200);
        $client->submit($page->selectButton('Speichern')->form(), [
            'host' => 'smtp.example.org',
            'port' => '465',
            'encryption' => 'tls',
            'user' => 'verein',
            'password' => self::PASSWORD,
            'from_address' => 'verein@example.org',
            'from_name' => 'Segelverein',
        ]);
        self::assertResponseRedirects();
        $page = LoginForm::followRedirects($client);
        self::assertResponseStatusCodeSame(200);
        self::assertEquals(self::settings('smtp.example.org'), self::stored());
        self::assertStringNotContainsString(self::PASSWORD, (string) $client->getResponse()->getContent());

        // The form as it is shown, with an empty password field.
        $client->submit($page->selectButton('Speichern')->form(), ['host' => 'mail.example.org']);
        self::assertResponseRedirects();
        $page = LoginForm::followRedirects($client);
        self::assertEquals(self::settings('mail.example.org'), self::stored());
        self::assertStringNotContainsString(self::PASSWORD, (string) $client->getResponse()->getContent());

        $reason = '550 Unbekannter Empfänger';
        self::server()->refusals['anna@example.org'] = $reason;
        $client->submit($page->selectButton('Testmail senden')->form(), ['recipient' => 'anna@example.org']);
        $answer = LoginForm::followRedirects($client);
        self::assertStringContainsString($reason, $answer->filter('body')->text());
        self::assertStringNotContainsString(self::PASSWORD, (string) $client->getResponse()->getContent());

        $mails = self::mails();
        self::assertCount(1, $mails, 'The test mail is not in the outbox once.');
        self::assertStringContainsString('anna@example.org', $mails[0]->getRecipient());
        self::assertSame(MailState::Failed, $mails[0]->getState());
        self::assertStringContainsString($reason, (string) $mails[0]->getError());
    }

    #[Test]
    public function MAIL_04_TestMailIsTriedOnce(): void
    {
        $client = self::clientWithSettings();
        $reason = 'Connection could not be established';
        self::server()->failures['anna@example.org'] = new TransportException($reason);

        $answer = self::sendTestMail($client, 'anna@example.org');

        self::assertStringContainsString($reason, $answer->filter('body')->text());
        $mails = self::mails();
        self::assertCount(1, $mails);
        self::assertSame(MailState::Failed, $mails[0]->getState());
        self::assertSame(1, $mails[0]->getAttempts());

        // The server is back, and the next run has nothing to try.
        self::server()->failures = [];
        $runner = self::getContainer()->get(CronRunner::class);
        self::assertInstanceOf(CronRunner::class, $runner);
        self::assertTrue($runner->run(), 'Another run holds the lock.');
        self::assertSame([], self::server()->sent);
        self::assertSame(MailState::Failed, self::mails()[0]->getState());
    }

    #[Test]
    public function MAIL_07_TestMailHoldsToTheLimit(): void
    {
        $client = self::clientWithSettings();
        self::store()->saveLimit(new MailLimit(1, MailLimitPeriod::Day));

        $answer = self::sendTestMail($client, 'anna@example.org');
        self::assertCount(1, self::server()->sent);
        self::assertCount(0, $answer->filter('.alert-danger, .alert-warning'));

        $answer = self::sendTestMail($client, 'bert@example.org');
        self::assertCount(1, self::server()->sent, 'The test mail went beyond the limit.');
        self::assertCount(1, self::mails(), 'The test mail that was not sent is in the outbox.');
        $alert = $answer->filter('.alert-danger, .alert-warning');
        self::assertCount(1, $alert, 'The page does not say that the test mail was not sent.');
        self::assertMatchesRegularExpression('/Limit|Grenze|Begrenzung/i', $alert->text());
    }

    #[Test]
    public function MAIL_07_LimitIsSetOnThePage(): void
    {
        $client = self::clientWithSettings();

        $page = self::saveOnPage($client, ['limit_count' => '50', 'limit_period' => 'hour']);
        self::assertEquals(new MailLimit(50, MailLimitPeriod::Hour), self::store()->limit());
        $shown = $page->selectButton('Speichern')->form()->getPhpValues();
        self::assertSame(['50', 'hour'], [$shown['limit_count'], $shown['limit_period']]);

        self::saveOnPage($client, ['limit_count' => '']);
        self::assertNull(self::store()->limit(), 'There is a limit without a number.');
    }

    #[Test]
    public function MAIL_06_SwitchIsOnByDefault(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/mail/settings');
        self::assertTrue(self::isSwitchOn($page));

        self::store()->save(self::settings('smtp.example.org'), false);
        $page = self::saveOnPage($client, ['verify_certificate' => false]);
        self::assertFalse(self::isSwitchOn($page));
        self::assertFalse(self::stored()?->verifyCertificate);

        // The form as it is shown.
        $page = self::saveOnPage($client, ['host' => 'mail.example.org']);
        self::assertFalse(self::isSwitchOn($page), 'Saving something else switched the check on.');
        self::assertFalse(self::stored()?->verifyCertificate);
    }

    #[Test]
    public function MAIL_05_PeriodIsSetOnThePage(): void
    {
        $client = self::clientWithSettings();
        $page = $client->request('GET', '/system/mail/settings');
        self::assertSame('90', self::shownPeriod($page));

        $page = self::saveOnPage($client, ['keep_sent_days' => '30']);
        self::assertSame('30', self::shownPeriod($page));
        self::assertSame(30, self::store()->keepSentDays());

        $page = self::saveOnPage($client, ['keep_sent_days' => '']);
        self::assertSame('', self::shownPeriod($page));
        self::assertNull(self::store()->keepSentDays());
    }

    /** The administrator's client, with stored settings and one mail server for all requests. */
    private static function clientWithSettings(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        AdminFixture::logIn($client);
        self::store()->save(self::settings('smtp.example.org'), false);

        return $client;
    }

    /**
     * Changes these fields of the form as it is shown.
     *
     * @param array<string, string|bool> $values
     *
     * @return Crawler the settings page as it is shown afterwards
     */
    private static function saveOnPage(KernelBrowser $client, array $values): Crawler
    {
        $page = $client->request('GET', '/system/mail/settings');
        self::assertResponseStatusCodeSame(200);
        $client->submit($page->selectButton('Speichern')->form(), $values);
        self::assertResponseRedirects();
        LoginForm::followRedirects($client);

        return $client->request('GET', '/system/mail/settings');
    }

    private static function sendTestMail(KernelBrowser $client, string $recipient): Crawler
    {
        $page = $client->request('GET', '/system/mail/settings');
        self::assertResponseStatusCodeSame(200);
        $client->submit($page->selectButton('Testmail senden')->form(), ['recipient' => $recipient]);

        return LoginForm::followRedirects($client);
    }

    private static function isSwitchOn(Crawler $page): bool
    {
        $switch = $page->filter('input[type="checkbox"][name="verify_certificate"]');
        self::assertCount(1, $switch, 'The page has no switch for the check of the certificate.');

        return $switch->attr('checked') !== null;
    }

    private static function shownPeriod(Crawler $page): string
    {
        $field = $page->filter('input[name="keep_sent_days"]');
        self::assertCount(1, $field, 'The page has no field for the period.');

        return (string) $field->attr('value');
    }

    /** @return list<MailMessage> the mails in the outbox */
    private static function mails(): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        return $entityManager->getRepository(MailMessage::class)->findAll();
    }

    private static function server(): RecordingTransportFactory
    {
        $server = self::getContainer()->get(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);

        return $server;
    }

    private static function store(): MailSettingsStore
    {
        $store = self::getContainer()->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);

        return $store;
    }

    private static function settings(string $host): MailSettings
    {
        return new MailSettings($host, 465, MailEncryption::Tls, 'verein', self::PASSWORD, 'verein@example.org', 'Segelverein');
    }

    private static function stored(): ?MailSettings
    {
        return self::store()->load();
    }
}
