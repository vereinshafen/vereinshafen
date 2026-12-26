<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;

/** Keeps the states of the recipients and of the mailings in line with the outbox. */
#[Autoconfigure(public: true)]
final readonly class MailingTracker
{
    public function __construct(private EntityManagerInterface $entities, private MailService $mails, private Actor $actor)
    {
    }

    /** From MailStateChanged: the recipient with this outbox id takes over the state. Unchecked: it only copies the state of a mail the outbox already holds, and the event comes from the mail service. */
    // @phpstan-ignore vereinshafen.unaskedWrite (mirrors the state of the mail queue, whose actions were checked)
    public function follow(int $mailMessageId, MailState $state): void
    {
        $recipientState = match ($state) {
            MailState::Queued => RecipientState::Queued,
            MailState::Sent => RecipientState::Sent,
            MailState::Failed => RecipientState::Failed,
            MailState::Sending => null,
        };
        if ($recipientState === null) {
            return;
        }
        $changed = $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :state WHERE r.mailMessageId = :id AND r.state <> :state')
            ->setParameter('state', $recipientState)
            ->setParameter('id', $mailMessageId)
            ->execute();
        $this->finishMailings();
        if ($changed > 0 && $recipientState !== RecipientState::Queued) {
            // A result after the mailing has ended moves its end.
            $this->entities->createQuery('UPDATE ' . Mailing::class . ' m SET m.finishedAt = :now WHERE m.state IN (:ended) AND m.id IN (SELECT IDENTITY(r.mailing) FROM ' . Recipient::class . ' r WHERE r.mailMessageId = :id)')
                ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE)
                ->setParameter('ended', [MailingState::Done, MailingState::Stopped])
                ->setParameter('id', $mailMessageId)
                ->execute();
        }
    }

    /**
     * For recipients whose member is gone: their mails are deleted, also those to an earlier address, name and address go.
     * Every queued recipient whose mail no longer exists counts as failed. Idempotent.
     */
    public function clearDeleted(): void
    {
        $this->actor->requireSystem();
        /** @var list<array{id: int, mailMessageId: int|null}> $rows */
        $rows = $this->entities->createQuery('SELECT r.id, r.mailMessageId FROM ' . Recipient::class . ' r WHERE r.member IS NULL AND (r.mailMessageId IS NOT NULL OR r.name IS NOT NULL OR r.email IS NOT NULL)')->getArrayResult();
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->entities->wrapInTransaction(function () use ($chunk): void {
                $ids = array_map(static fn(array $row): int => (int) $row['id'], $chunk);
                $mailIds = [];
                foreach ($chunk as $row) {
                    if ($row['mailMessageId'] !== null) {
                        $mailIds[] = (int) $row['mailMessageId'];
                    }
                }
                $this->mails->forget($mailIds);
                $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :failed WHERE r.id IN (:ids) AND r.state = :queued AND r.mailMessageId IS NOT NULL AND NOT EXISTS (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.id = r.mailMessageId)')
                    ->setParameter('failed', RecipientState::Failed)
                    ->setParameter('queued', RecipientState::Queued)
                    ->setParameter('ids', $ids)
                    ->execute();
                $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.name = NULL, r.email = NULL, r.mailMessageId = NULL WHERE r.id IN (:ids)')
                    ->setParameter('ids', $ids)
                    ->execute();
            });
        }
        $this->finishMailings();
    }

    /** Everything the events may have missed: outbox states, stuck mails, finished mailings, clearDeleted(). */
    public function align(): void
    {
        $this->actor->requireSystem();
        foreach ([[MailState::Sent, RecipientState::Sent], [MailState::Failed, RecipientState::Failed], [MailState::Queued, RecipientState::Queued]] as [$mail, $recipient]) {
            if ($recipient !== RecipientState::Queued) {
                $this->touchDone('r.state <> :recipient AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :mail)', ['recipient' => $recipient, 'mail' => $mail]);
            }
            $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :recipient WHERE r.state <> :recipient AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :mail)')
                ->setParameter('recipient', $recipient)
                ->setParameter('mail', $mail)
                ->execute();
        }
        $limit = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . MailMessage::STUCK_SECONDS . ' seconds');
        $this->touchDone('r.state <> :unclear AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :sending AND m.claimedAt < :limit)', ['unclear' => RecipientState::Unclear, 'sending' => MailState::Sending, 'limit' => $limit], ['limit' => Types::DATETIME_IMMUTABLE]);
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :unclear WHERE r.state <> :unclear AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :sending AND m.claimedAt < :limit)')
            ->setParameter('unclear', RecipientState::Unclear)
            ->setParameter('sending', MailState::Sending)
            ->setParameter('limit', $limit, Types::DATETIME_IMMUTABLE)
            ->execute();
        $this->releaseGoneMails();
        $this->finishMailings();
        $this->clearDeleted();
    }

    /** A recipient whose mail has left the outbox keeps its state; one still queued counts as failed. */
    private function releaseGoneMails(): void
    {
        $gone = 'r.mailMessageId IS NOT NULL AND NOT EXISTS (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.id = r.mailMessageId)';
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :failed WHERE r.state = :queued AND ' . $gone)
            ->setParameter('failed', RecipientState::Failed)
            ->setParameter('queued', RecipientState::Queued)
            ->execute();
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.mailMessageId = NULL WHERE r.state <> :queued AND ' . $gone)
            ->setParameter('queued', RecipientState::Queued)->execute();
    }

    /**
     * Moves the end of every finished mailing with a recipient that matches the condition, before that recipient changes.
     *
     * @param literal-string        $condition
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $types
     */
    private function touchDone(string $condition, array $parameters, array $types = []): void
    {
        $query = $this->entities->createQuery('UPDATE ' . Mailing::class . ' g SET g.finishedAt = :now WHERE g.state IN (:ended) AND EXISTS (SELECT r.id FROM ' . Recipient::class . ' r WHERE r.mailing = g AND ' . $condition . ')')
            ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE)
            ->setParameter('ended', [MailingState::Done, MailingState::Stopped]);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value, $types[$name] ?? null);
        }
        $query->execute();
    }

    private function finishMailings(): void
    {
        $this->entities->createQuery('UPDATE ' . Mailing::class . ' m SET m.state = :done, m.finishedAt = :now WHERE m.state = :sending AND NOT EXISTS (SELECT q.id FROM ' . Recipient::class . ' q WHERE q.mailing = m AND q.state = :queued)')
            ->setParameter('done', MailingState::Done)
            ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE)
            ->setParameter('sending', MailingState::Sending)
            ->setParameter('queued', RecipientState::Queued)
            ->execute();
    }
}
