<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailState;

/** Keeps the states of the recipients and of the mailings in line with the outbox. */
#[Autoconfigure(public: true)]
final readonly class MailingTracker
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    /** From MailStateChanged: the recipient with this outbox id takes over the state. */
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
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :state WHERE r.mailMessageId = :id AND r.state <> :state')
            ->setParameter('state', $recipientState)
            ->setParameter('id', $mailMessageId)
            ->execute();
        $this->finishMailings();
    }

    /** Removes name and address of recipients whose member is gone. */
    public function clearDeleted(): void
    {
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.name = NULL, r.email = NULL WHERE r.member IS NULL AND (r.name IS NOT NULL OR r.email IS NOT NULL)')
            ->execute();
    }

    /** Everything the events may have missed: outbox states, stuck mails, finished mailings, clearDeleted(). */
    public function align(): void
    {
        foreach ([[MailState::Sent, RecipientState::Sent], [MailState::Failed, RecipientState::Failed], [MailState::Queued, RecipientState::Queued]] as [$mail, $recipient]) {
            $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :recipient WHERE r.state <> :recipient AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :mail)')
                ->setParameter('recipient', $recipient)
                ->setParameter('mail', $mail)
                ->execute();
        }
        $limit = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . MailMessage::STUCK_SECONDS . ' seconds');
        $this->entities->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :failed WHERE r.state <> :failed AND r.mailMessageId IN (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.state = :sending AND m.claimedAt < :limit)')
            ->setParameter('failed', RecipientState::Failed)
            ->setParameter('sending', MailState::Sending)
            ->setParameter('limit', $limit, Types::DATETIME_IMMUTABLE)
            ->execute();
        $this->finishMailings();
        $this->clearDeleted();
    }

    private function finishMailings(): void
    {
        $this->entities->createQuery('UPDATE ' . Mailing::class . ' m SET m.state = :done WHERE m.state = :sending AND NOT EXISTS (SELECT q.id FROM ' . Recipient::class . ' q WHERE q.mailing = m AND q.state = :queued)')
            ->setParameter('done', MailingState::Done)
            ->setParameter('sending', MailingState::Sending)
            ->setParameter('queued', RecipientState::Queued)
            ->execute();
    }
}
