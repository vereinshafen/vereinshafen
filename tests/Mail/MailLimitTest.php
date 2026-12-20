<?php

namespace Vereinshafen\Core\Tests\Mail;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailLimit;
use Vereinshafen\Core\Mail\MailLimitPeriod;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class MailLimitTest extends MembersTestCase
{
    use ClockSensitiveTrait;

    protected static function modules(): array
    {
        return [];
    }

    /** @return iterable<string, array{string, int}> */
    public static function periods(): iterable
    {
        yield 'minute' => ['minute', 60];
        yield 'hour' => ['hour', 3600];
        yield 'day' => ['day', 86400];
    }

    #[Test]
    #[DataProvider('periods')]
    public function MAIL_07_RestLeavesInTheNextPeriod(string $period, int $seconds): void
    {
        self::saveMailSettings();
        // Amid a minute, an hour and a day, so a period of the calendar would end too early.
        self::mockTime(new DateTimeImmutable('2026-03-10 15:40:35 UTC'));
        self::service(MailSettingsStore::class)->saveLimit(new MailLimit(2, MailLimitPeriod::from($period)));
        // The period starts with the first mail, not with the setting.
        self::advance(20);
        $addresses = ['anna@example.org', 'bert@example.org', 'cora@example.org', 'dora@example.org', 'emil@example.org'];
        // One second apart: the queue sorts by whole seconds and promises no order within one.
        $ids = array_map(static function (string $address): int {
            self::advance(1);

            return self::send($address);
        }, $addresses);

        self::runCron();
        self::assertSame(array_slice($addresses, 0, 2), self::sentTo());
        self::advance($seconds - 5);
        self::runCron();
        self::assertCount(2, self::sentTo(), 'The next period began too early.');
        foreach (array_slice($ids, 2) as $id) {
            $mail = self::stored(MailMessage::class, ['id' => $id]);
            self::assertSame(MailState::Queued, $mail->getState());
            self::assertSame(0, $mail->getAttempts(), 'Waiting for the next period counts as an attempt.');
        }

        self::advance(10);
        self::runCron();
        self::assertCount(4, self::sentTo());
        self::advance($seconds + 5);
        self::runCron();
        self::assertEqualsCanonicalizing($addresses, self::sentTo());
    }

    #[Test]
    public function MAIL_07_UnreachableServerUsesNothingUp(): void
    {
        self::saveMailSettings();
        self::mockTime();
        self::service(MailSettingsStore::class)->saveLimit(new MailLimit(1, MailLimitPeriod::Hour));
        self::mailServer()->failures['anna@example.org'] = new TransportException('Connection could not be established');

        $unreachable = self::send('anna@example.org');
        self::runCron();
        self::assertSame(1, self::stored(MailMessage::class, ['id' => $unreachable])->getAttempts());

        self::send('bert@example.org');
        self::advance(1);
        self::send('cora@example.org');
        self::runCron();
        self::assertSame(['bert@example.org'], self::sentTo());
    }

    #[Test]
    public function MAIL_07_UnreachableServerDoesNotStartThePeriod(): void
    {
        self::saveMailSettings();
        self::mockTime();
        self::service(MailSettingsStore::class)->saveLimit(new MailLimit(1, MailLimitPeriod::Hour));
        self::mailServer()->failures['anna@example.org'] = new TransportException('Connection could not be established');
        self::send('anna@example.org');
        self::runCron();

        // Bert's period begins with his mail, not with the attempt that never reached the server.
        self::advance(3000);
        self::send('bert@example.org');
        self::advance(1);
        self::send('cora@example.org');
        self::runCron();
        self::advance(1000);
        self::runCron();
        self::assertSame(['bert@example.org'], self::sentTo());
    }

    private static function send(string $address): int
    {
        return self::service(MailService::class)->send(new MailAddress($address), 'Moin', 'Hallo');
    }
}
