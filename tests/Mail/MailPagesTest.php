<?php

namespace Vereinshafen\Core\Tests\Mail;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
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
        self::asMember(static fn() => $client->submit($retry));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(MailState::Failed, self::state($anna), 'The refused account queued the mail.');
        $client->loginUser($admin, AdminFixture::FIREWALL);
        self::asMember(static fn() => $client->request('GET', '/system/mail/failed'));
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

    /**
     * Runs a request as an account that is not the administrator. Only the
     * administrator can log in so far, so the account takes its place after
     * the firewall, which listens with priority 8. Log in again afterwards.
     *
     * @param callable(): mixed $request
     */
    private static function asMember(callable $request): void
    {
        $dispatcher = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        $tokens = self::service(TokenStorageInterface::class, 'security.token_storage');
        $listener = static function (RequestEvent $event) use ($tokens): void {
            if ($event->isMainRequest()) {
                $member = new TestPrincipal('member:1');
                $tokens->setToken(new UsernamePasswordToken($member, AdminFixture::FIREWALL, $member->getRoles()));
            }
        };
        $dispatcher->addListener(KernelEvents::REQUEST, $listener, 7);
        try {
            $request();
        } finally {
            $dispatcher->removeListener(KernelEvents::REQUEST, $listener);
        }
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
    private static function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
