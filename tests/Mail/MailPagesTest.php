<?php

namespace Vereinshafen\Core\Tests\Mail;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\RecordingTransportFactory;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class MailPagesTest extends ModuleTestCase
{
    private const string REASON = '550 Unbekannter Empfänger';

    #[Test]
    public function MAIL_03_FailedMailsAreSentAgain(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $admin = AdminFixture::logIn($client);

        $settings = new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Segelverein');
        self::service(MailSettingsStore::class)->save($settings, false);
        $server = self::service(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);
        $refused = ['anna@example.org', 'bert@example.org', 'cora@example.org'];
        $server->refusals = array_fill_keys($refused, self::REASON);

        [$anna, $bert, $cora] = array_map(self::send(...), $refused);
        $sent = self::send('dora@example.org');
        $stuck = self::send('emil@example.org');
        // As left by a process that was killed while it sent the mail.
        self::connection()->update(
            'core__mail_message',
            ['state' => MailState::Sending->value, 'claimed_at' => gmdate('Y-m-d H:i:s', time() - MailMessage::STUCK_SECONDS - 60)],
            ['id' => $stuck]
        );
        self::runCron();
        self::assertSame(MailState::Sent, self::state($sent));
        $server->refusals = [];

        $page = self::failedMails($client);
        self::assertCount(4, $page->filter('[data-list-row]'), 'The page does not show exactly the failed and the stuck mails.');
        foreach ($refused as $recipient) {
            self::assertStringContainsString(self::REASON, self::row($page, $recipient)->text());
        }
        self::assertStringContainsString('unklar', self::row($page, 'emil@example.org')->text());

        // One failed mail.
        $retry = self::row($page, 'anna@example.org')->selectButton('Erneut senden')->form();

        // An account that is not the administrator is refused, also with a valid form.
        $member = new TestPrincipal('member:1');
        $member->during($client, static fn() => $client->submit($retry));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(MailState::Failed, self::state($anna), 'The refused account queued the mail.');
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $member->during($client, static fn() => $client->request('GET', '/system/mail/failed'));
        self::assertResponseStatusCodeSame(403);
        $client->loginUser($admin, AdminFixture::FIREWALL);

        $client->submit(self::row(self::failedMails($client), 'anna@example.org')->selectButton('Erneut senden')->form());
        self::assertResponseRedirects();
        self::assertSame(MailState::Queued, self::state($anna));
        self::assertSame(MailState::Failed, self::state($bert), 'Another mail was queued as well.');

        // The stuck mail, which may have arrived, only one by one.
        $client->submit(self::row(self::failedMails($client), 'emil@example.org')->selectButton('Erneut senden')->form());
        self::assertResponseRedirects();
        self::assertSame(MailState::Queued, self::state($stuck));

        // All other failed ones.
        $client->submit(self::failedMails($client)->selectButton('Alle erneut senden')->form());
        self::assertResponseRedirects();
        self::assertSame(MailState::Queued, self::state($bert));
        self::assertSame(MailState::Queued, self::state($cora));
        self::assertCount(1, $server->sent, 'A mail was sent before the cron run.');

        self::runCron();
        foreach ([$anna, $bert, $cora, $stuck] as $id) {
            self::assertSame(MailState::Sent, self::state($id));
        }
        self::assertCount(5, $server->sent);
        self::assertCount(0, self::failedMails($client)->filter('[data-list-row]'), 'A sent mail is still listed as failed.');
    }

    #[Test]
    public function MAIL_03_TimesAreRightInAnyPhpTimeZone(): void
    {
        $timeZone = date_default_timezone_get();
        // As a php.ini sets it, before the application starts.
        date_default_timezone_set('Europe/Berlin');
        try {
            $client = self::createClient();
            $client->disableReboot();
            AdminFixture::logIn($client);
            $claimed = self::send('anna@example.org');
            $failed = self::send('bert@example.org');
            self::connection()->update(
                'core__mail_message',
                ['state' => MailState::Sending->value, 'claimed_at' => gmdate('Y-m-d H:i:s')],
                ['id' => $claimed]
            );
            self::connection()->update(
                'core__mail_message',
                ['state' => MailState::Failed->value, 'error' => self::REASON, 'created_at' => '2026-01-02 10:00:00'],
                ['id' => $failed]
            );
            // The pages read the stored times, not the objects just created.
            self::service(EntityManagerInterface::class)->clear();

            $page = $client->request('GET', '/system/mail/' . $claimed);
            self::assertResponseStatusCodeSame(200);
            $text = $page->filter('body')->text();
            self::assertStringContainsString('anna@example.org', $text);
            self::assertStringNotContainsString('unklar', $text, 'A mail that is just being sent is shown as stuck.');

            self::assertStringContainsString('02.01.2026 11:00', self::row(self::failedMails($client), 'bert@example.org')->text());
        } finally {
            date_default_timezone_set($timeZone);
        }
    }

    /** @return iterable<string, array{string, string, bool}> template, recipient, whether a member holding "E-Mail verwalten" looks */
    public static function loginMails(): iterable
    {
        yield 'reset for the administrator' => ['login.reset', AdminFixture::EMAIL, true];
        yield 'reset for a member' => ['login.reset', 'anna@example.org', false];
        yield 'invitation' => ['login.invitation', 'anna@example.org', false];
        yield 'address confirmation' => ['members.email_confirm', 'anna@example.org', false];
    }

    #[Test]
    #[DataProvider('loginMails')]
    #[SkipDatabaseRollback]
    public function MAIL_18_LoginMailsHideTheirText(string $template, string $recipient, bool $byMailManager): void
    {
        // The templates come with the members and login modules.
        self::install(['members', 'login']);
        $client = self::createClient();
        $client->disableReboot();
        foreach (['members', 'login'] as $module) {
            self::service(MigrationRunner::class)->migrate($module);
        }
        AdminFixture::logIn($client);

        $secret = 'Geheimer-Schluessel-4711';
        $login = self::service(MailService::class)->sendTemplate($template, new MailAddress($recipient), [
            'name' => 'Quirin Zettelmann',
            'link' => 'https://verein.example.org/login/x/' . $secret,
            'valid_until' => '24.12.2026 18:00',
        ]);
        $ordinary = self::service(MailService::class)->send(new MailAddress('bert@example.org'), 'Moin', 'Die Regatta beginnt um zehn.');

        $show = static function (int $id) use ($client, $byMailManager): string {
            if (!$byMailManager) {
                $client->request('GET', '/system/mail/' . $id);
            } else {
                $container = $client->getContainer();
                $manager = new TestPrincipal('member:7');
                AccessFixture::grant($container, AccessFixture::role($container, 'Postwart ' . $id, ['core.mail.manage']), $manager->key(), null);
                $manager->during($client, static fn() => $client->request('GET', '/system/mail/' . $id));
            }
            self::assertResponseStatusCodeSame(200);

            return (string) $client->getResponse()->getContent();
        };

        $page = $show($login);
        self::assertStringContainsString($recipient, $page, 'The page does not show the mail.');
        self::assertStringNotContainsString($secret, $page, 'The page shows the link of the mail.');
        self::assertStringNotContainsString('Zettelmann', $page, 'The page shows the text of the mail.');
        self::assertStringContainsString('Anmeldelink', $page, 'The page does not say why the text is missing.');

        self::assertStringContainsString('Die Regatta beginnt um zehn.', $show($ordinary), 'The page of an ordinary mail does not show its text.');
    }

    private static function failedMails(KernelBrowser $client): Crawler
    {
        $page = $client->request('GET', '/system/mail/failed');
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    private static function row(Crawler $page, string $recipient): Crawler
    {
        $rows = $page->filter('[data-list-row]')->reduce(
            static fn(Crawler $row): bool => str_contains($row->text(), $recipient)
        );
        self::assertCount(1, $rows, sprintf('The page does not show the mail to %s once.', $recipient));

        return $rows;
    }

    private static function send(string $address): int
    {
        return self::service(MailService::class)->send(new MailAddress($address), 'Moin', 'Hallo');
    }

    private static function runCron(): void
    {
        self::assertTrue(self::service(CronRunner::class)->run(), 'Another run holds the lock.');
    }

    private static function state(int $id): MailState
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $mail = $entityManager->find(MailMessage::class, $id);
        self::assertInstanceOf(MailMessage::class, $mail);

        return $mail->getState();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
