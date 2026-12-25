<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Background\ScheduledTaskInterface;

/** Once a day: deletes sent mails by their sending, failed and stuck ones by their creation; waiting mails stay. */
final class MailExpiryTask implements ScheduledTaskInterface
{
    public function __construct(private readonly MailSettingsStore $store, private readonly Connection $connection, private readonly Actor $actor)
    {
    }

    public function key(): string
    {
        return 'core.mail.expire';
    }

    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return $lastRun === null || $lastRun->modify('+1 day') <= $now;
    }

    public function run(): void
    {
        $this->actor->requireSystem();
        $days = $this->store->keepSentDays();
        if ($days === null || $days <= 0) {
            return;
        }
        $limit = (new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stuck = (new DateTimeImmutable('-' . MailMessage::STUCK_SECONDS . ' seconds', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $this->connection->executeStatement(
            'DELETE FROM core__mail_message WHERE (state = ? AND sent_at < ?) OR (state = ? AND created_at < ?) OR (state = ? AND claimed_at < ? AND created_at < ?)',
            [MailState::Sent->value, $limit, MailState::Failed->value, $limit, MailState::Sending->value, $stuck, $limit],
        );
    }
}
