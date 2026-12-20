<?php

namespace Vereinshafen\Core\Tests\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailStateChanged;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\Core\Mail\SendMail;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\RecordingTransportFactory;

final class OutboxTest extends ModuleTestCase
{
    #[Test]
    public function MAIL_03_IsSentInTheBackground(): void
    {
        self::saveSettings();
        $events = [];
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(
            MailStateChanged::class,
            static function (MailStateChanged $event) use (&$events): void {
                $events[] = $event;
            }
        );

        $id = self::service(MailService::class)->send(new MailAddress('anna@example.org', 'Anna'), 'Moin', 'Hallo Anna', 'alpha:7');
        self::assertSame(MailState::Queued, self::mail($id)->getState());
        self::assertSame([], self::server()->sent, 'The mail was sent by the caller.');

        self::runCron();
        self::assertCount(1, self::server()->sent);
        $sent = self::server()->sent[0];
        self::assertInstanceOf(Email::class, $sent);
        self::assertEquals([new Address('anna@example.org', 'Anna')], $sent->getTo());
        self::assertEquals([new Address('verein@example.org', 'Segelverein')], $sent->getFrom());
        self::assertSame('Moin', $sent->getSubject());
        self::assertSame('Hallo Anna', $sent->getTextBody());
        self::assertSame(MailState::Sent, self::mail($id)->getState());
        self::assertEquals([new MailStateChanged($id, 'alpha:7', MailState::Sent)], $events);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function failures(): iterable
    {
        yield 'refused by the server' => ['refused', '/550 Unbekannter Empfänger/', true];
        yield 'without settings' => ['no settings', '/Einstellungen/i', false];
        yield 'with an unreadable password' => ['unreadable password', '/Passwort/i', false];
    }

    /**
     * @param string $reason   pattern of the stored reason
     * @param bool   $nextSent whether the cause leaves the next mail of the same run alone
     */
    #[Test]
    #[DataProvider('failures')]
    public function MAIL_03_FailureKeepsTheReason(string $cause, string $reason, bool $nextSent): void
    {
        if ($cause !== 'no settings') {
            self::saveSettings();
        }
        if ($cause === 'refused') {
            self::server()->refusals['anna@example.org'] = '550 Unbekannter Empfänger';
        }
        if ($cause === 'unreadable password') {
            self::assertSame(1, self::connection()->update('core__setting', ['value' => '"v1:AAAA"'], ['name' => 'mail.password']));
        }

        $failed = self::send('anna@example.org');
        $next = self::send('bert@example.org');
        self::runCron();

        self::assertSame(MailState::Failed, self::mail($failed)->getState());
        self::assertMatchesRegularExpression($reason, (string) self::mail($failed)->getError());
        self::assertSame($nextSent ? MailState::Sent : MailState::Failed, self::mail($next)->getState());

        // The cause is gone: new mails are sent, the failed one stays as it is.
        $attempts = self::mail($failed)->getAttempts();
        self::server()->refusals = [];
        self::saveSettings();
        $later = self::send('cora@example.org');
        self::runCron();

        self::assertSame(MailState::Sent, self::mail($later)->getState());
        self::assertSame(MailState::Failed, self::mail($failed)->getState(), 'The failed mail was tried again.');
        self::assertSame($attempts, self::mail($failed)->getAttempts(), 'The failed mail was tried again.');
        self::assertCount($nextSent ? 2 : 1, self::server()->sent);
    }

    #[Test]
    public function MAIL_03_IsNeverSentTwice(): void
    {
        self::saveSettings();
        $service = self::service(MailService::class);

        $sent = self::send('anna@example.org');
        self::runCron();
        self::deliverAgain($sent);
        self::assertCount(1, self::server()->sent, 'A message delivered twice sent the mail twice.');

        $cutOff = self::send('bert@example.org');
        $claimedAt = self::claim($cutOff, '-9 minutes');
        self::runCron();
        self::assertFalse(self::mail($cutOff)->isStuck($claimedAt->modify('+599 seconds')));
        self::assertTrue(self::mail($cutOff)->isStuck($claimedAt->modify('+601 seconds')));
        self::assertFalse($service->retry($cutOff), 'A mail that may still be on its way was queued again.');

        self::claim($cutOff, '-11 minutes');
        self::deliverAgain($cutOff);
        self::assertSame(MailState::Sending, self::mail($cutOff)->getState());
        self::assertCount(1, self::server()->sent, 'The mail that was cut off was sent by itself.');

        self::assertTrue($service->retry($cutOff), 'The stuck mail was not queued again.');
        self::runCron();
        self::assertSame(MailState::Sent, self::mail($cutOff)->getState());
        self::assertCount(2, self::server()->sent);
    }

    private static function saveSettings(): void
    {
        $settings = new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, 'verein', 'geheim', 'verein@example.org', 'Segelverein');
        self::service(MailSettingsStore::class)->save($settings, false);
    }

    private static function send(string $address): int
    {
        return self::service(MailService::class)->send(new MailAddress($address), 'Moin', 'Hallo');
    }

    private static function runCron(): void
    {
        self::assertTrue(self::service(CronRunner::class)->run(), 'Another run holds the lock.');
    }

    /** As after a worker that was killed before it removed its message. */
    private static function deliverAgain(int $id): void
    {
        self::service(MessageBusInterface::class, 'messenger.default_bus')->dispatch(new SendMail($id));
        self::runCron();
    }

    /** As left by a process that was killed while it sent the mail. */
    private static function claim(int $id, string $when): DateTimeImmutable
    {
        $claimedAt = new DateTimeImmutable($when, new DateTimeZone('UTC'));
        self::connection()->update(
            'core__mail_message',
            ['state' => MailState::Sending->value, 'claimed_at' => $claimedAt],
            ['id' => $id],
            ['claimed_at' => Types::DATETIME_IMMUTABLE]
        );

        return $claimedAt;
    }

    private static function mail(int $id): MailMessage
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $mail = $entityManager->find(MailMessage::class, $id);
        self::assertInstanceOf(MailMessage::class, $mail);

        return $mail;
    }

    private static function server(): RecordingTransportFactory
    {
        $server = self::service(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);

        return $server;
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
