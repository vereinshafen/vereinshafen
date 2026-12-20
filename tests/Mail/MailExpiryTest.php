<?php

namespace Vereinshafen\Core\Tests\Mail;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class MailExpiryTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return [];
    }

    /** @return iterable<string, array{int|false|null, list<string>}> */
    public static function periods(): iterable
    {
        $after90 = ['sent 91 days ago', 'failed, 91 days old', 'unclear, 91 days old'];
        yield 'never saved: 90 days' => [false, $after90];
        yield '30 days' => [30, [...$after90, 'sent 89 days ago', 'failed, 89 days old', 'unclear, 89 days old']];
        yield 'empty' => [null, []];
        yield '0' => [0, []];
    }

    /**
     * @param int|false|null $days    the period that is saved; false: none is
     * @param list<string>   $deleted
     */
    #[Test]
    #[DataProvider('periods')]
    public function MAIL_05_OldMailsAreDeleted(int|false|null $days, array $deleted): void
    {
        $mails = [
            'sent 91 days ago' => self::mail(MailState::Sent, created: 91, handled: 91),
            'sent 89 days ago' => self::mail(MailState::Sent, created: 120, handled: 89),
            'sent 29 days ago' => self::mail(MailState::Sent, created: 120, handled: 29),
            'failed, 91 days old' => self::mail(MailState::Failed, created: 91, handled: 1),
            'failed, 89 days old' => self::mail(MailState::Failed, created: 89, handled: 1),
            'failed, 29 days old' => self::mail(MailState::Failed, created: 29, handled: 1),
            'unclear, 91 days old' => self::mail(MailState::Sending, created: 91, handled: 1),
            'unclear, 89 days old' => self::mail(MailState::Sending, created: 89, handled: 1),
            'unclear, 29 days old' => self::mail(MailState::Sending, created: 29, handled: 1),
            'being sent, 120 days old' => self::mail(MailState::Sending, created: 120, handled: 0),
            'waiting, 120 days old' => self::mail(MailState::Queued, created: 120),
        ];
        if ($days !== false) {
            self::service(MailSettingsStore::class)->saveKeepSentDays($days);
        }

        self::runCron();

        self::assertEqualsCanonicalizing($deleted, array_keys(array_diff($mails, self::mailIds())));
    }

    /**
     * A mail in the outbox.
     *
     * @param int      $created days since it was written
     * @param int|null $handled days since its last attempt began, and since it was sent if it was
     */
    private static function mail(MailState $state, int $created, ?int $handled = null): int
    {
        $id = self::service(MailService::class)->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo');
        $ago = static fn(?int $days): ?string => $days === null ? null : (new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        self::connection()->update('core__mail_message', [
            'state' => $state->value,
            'created_at' => $ago($created),
            'claimed_at' => $ago($handled),
            'sent_at' => $state === MailState::Sent ? $ago($handled) : null,
        ], ['id' => $id]);

        return $id;
    }
}
