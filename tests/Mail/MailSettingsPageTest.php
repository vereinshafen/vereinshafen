<?php

namespace Vereinshafen\Core\Tests\Mail;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\RecordingTransportFactory;

final class MailSettingsPageTest extends WebTestCase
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
        $server = self::getContainer()->get(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);
        $server->refusals['anna@example.org'] = $reason;
        $client->submit($page->selectButton('Testmail senden')->form(), ['recipient' => 'anna@example.org']);
        $answer = LoginForm::followRedirects($client);
        self::assertStringContainsString($reason, $answer->filter('body')->text());
        self::assertStringNotContainsString(self::PASSWORD, (string) $client->getResponse()->getContent());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $mails = $entityManager->getRepository(MailMessage::class)->findAll();
        self::assertCount(1, $mails, 'The test mail is not in the outbox once.');
        self::assertStringContainsString('anna@example.org', $mails[0]->getRecipient());
        self::assertSame(MailState::Failed, $mails[0]->getState());
        self::assertStringContainsString($reason, (string) $mails[0]->getError());
    }

    private static function settings(string $host): MailSettings
    {
        return new MailSettings($host, 465, MailEncryption::Tls, 'verein', self::PASSWORD, 'verein@example.org', 'Segelverein');
    }

    private static function stored(): ?MailSettings
    {
        $store = self::getContainer()->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);

        return $store->load();
    }
}
