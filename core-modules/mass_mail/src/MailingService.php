<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Throwable;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Members\Member\Member;

#[Autoconfigure(public: true)]
final class MailingService
{
    /** @var list<MailingState> */
    private const array ENDED = [MailingState::Done, MailingState::Stopped];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RecipientFinder $finder,
        private readonly MailService $mail,
        private readonly FileStorage $files,
        private readonly MailHtml $html,
        private readonly Actor $actor,
    ) {
    }

    /**
     * Changes the draft with this id; creates a new one when $id is null, unknown or no longer a draft.
     *
     * @return int its id
     */
    public function saveDraft(?int $id, string $subject, string $body, RecipientSelection $selection): int
    {
        // The locking read comes first: a send that is running holds the row, and the state is read after it.
        $this->entityManager->getConnection()->beginTransaction();
        try {
            $mailing = $id === null ? null : $this->entityManager->find(Mailing::class, $id, LockMode::PESSIMISTIC_WRITE);
            if ($mailing !== null) {
                $this->entityManager->refresh($mailing, LockMode::PESSIMISTIC_WRITE);
            }
            if ($mailing !== null && $mailing->getState() === MailingState::Draft) {
                $mailing->change($subject, $this->html->sanitize($body), $selection);
            } else {
                $mailing = new Mailing($subject, $this->html->sanitize($body), $selection, $this->author());
                $this->entityManager->persist($mailing);
            }
            $this->entityManager->flush();
            $this->entityManager->getConnection()->commit();
        } catch (Throwable $exception) {
            $this->entityManager->getConnection()->rollBack();

            throw $exception;
        }

        return (int) $mailing->getId();
    }

    /**
     * Creates a draft ($id null) or changes an open one.
     *
     * @return int|null null: the mailing is no draft any more
     */
    public function keepDraft(?int $id, string $subject, string $body, RecipientSelection $selection): ?int
    {
        if ($id === null) {
            return $this->saveDraft(null, $subject, $body, $selection);
        }
        // The locking read comes first, as in saveDraft().
        $this->entityManager->getConnection()->beginTransaction();
        try {
            $mailing = $this->entityManager->find(Mailing::class, $id, LockMode::PESSIMISTIC_WRITE);
            if ($mailing !== null) {
                $this->entityManager->refresh($mailing, LockMode::PESSIMISTIC_WRITE);
            }
            $open = $mailing !== null && $mailing->getState() === MailingState::Draft;
            if ($open) {
                $mailing->change($subject, $this->html->sanitize($body), $selection);
                $this->entityManager->flush();
            }
            $this->entityManager->getConnection()->commit();
        } catch (Throwable $exception) {
            $this->entityManager->getConnection()->rollBack();

            throw $exception;
        }

        return $open ? $id : null;
    }

    /** @return bool false: there is no such draft */
    public function deleteDraft(int $id): bool
    {
        $fileIds = $this->fileIds($id);
        $deleted = $this->entityManager->createQuery('DELETE ' . Mailing::class . ' m WHERE m.id = :id AND m.state = :draft')
            ->setParameter('id', $id)
            ->setParameter('draft', MailingState::Draft)
            ->execute();
        if ($deleted === 0) {
            return false;
        }
        $loaded = $this->entityManager->getUnitOfWork()->tryGetById($id, Mailing::class);
        if ($loaded instanceof Mailing) {
            $this->entityManager->detach($loaded);
        }
        $this->deleteFiles($fileIds);

        return true;
    }

    /** NotADraft also for an unknown id; NoRecipients leaves the draft as it is. */
    public function send(int $id): SendResult
    {
        // Loaded before the transaction: a select before the conditional update deadlocks on MariaDB.
        $mailing = $this->entityManager->find(Mailing::class, $id);
        if ($mailing === null || $mailing->getState() !== MailingState::Draft) {
            return SendResult::NotADraft;
        }
        $set = $this->finder->find($mailing->getSelection());
        if ($set->reachable === []) {
            return SendResult::NoRecipients;
        }

        $sent = $this->entityManager->getConnection()->transactional(function () use ($id, $mailing, $set): bool {
            // This has to be the first statement: only one of two parallel sends changes the row.
            $changed = $this->entityManager->createQuery('UPDATE ' . Mailing::class . ' m SET m.state = :sending WHERE m.id = :id AND m.state = :draft')
                ->execute(['sending' => MailingState::Sending, 'draft' => MailingState::Draft, 'id' => $id]);
            if ($changed === 0) {
                return false;
            }

            // After the conditional update: the draft cannot change any more, the files are those to send.
            $fileIds = $this->fileIds($id);
            $recipients = [];
            foreach ([...$set->reachable, ...$set->withoutAddress] as $view) {
                $member = $this->entityManager->getReference(Member::class, $view->id);
                if ($member === null) {
                    continue;
                }
                $name = $view->firstName . ' ' . $view->lastName;
                $recipient = new Recipient($mailing, $member, $name, $view->email, $view->email === null ? RecipientState::NoAddress : RecipientState::Queued);
                $this->entityManager->persist($recipient);
                $recipients[] = [$recipient, $view];
            }
            $this->entityManager->flush();

            foreach ($recipients as [$recipient, $view]) {
                if ($view->email === null) {
                    continue;
                }
                $recipient->setMailMessageId($this->mail->sendHtml(
                    new MailAddress($view->email, $recipient->getName() ?? ''),
                    Placeholders::render($mailing->getSubject(), $view),
                    $this->html->fill($mailing->getBody(), Placeholders::values($view)),
                    'mass_mail:' . $recipient->getId(),
                    $fileIds
                ));
            }
            $this->entityManager->flush();

            return true;
        });
        if (!$sent) {
            return SendResult::NotADraft;
        }
        $this->entityManager->refresh($mailing);

        return SendResult::Sent;
    }

    /**
     * Stops a mailing that is being sent: the mails still waiting are deleted, their recipients stay unsent. A mail on its way arrives or fails as it will.
     *
     * @return bool false: the mailing is not being sent (any more)
     */
    public function stop(int $id): bool
    {
        // Read before the transaction: a select inside it opens the snapshot of MariaDB (innodb_snapshot_isolation),
        // and every row the sender commits afterwards makes the later statements fail with error 1020.
        // The ids of a mailing that is being sent are all committed; those of a draft would not be.
        $mailing = $this->entityManager->find(Mailing::class, $id);
        if ($mailing === null || $mailing->getState() !== MailingState::Sending) {
            return false;
        }
        /** @var list<array{mailMessageId: int}> $rows */
        $rows = $this->entityManager->createQuery('SELECT r.mailMessageId FROM ' . Recipient::class . ' r WHERE r.mailing = :id AND r.state = :queued AND r.mailMessageId IS NOT NULL')
            ->setParameter('id', $id)
            ->setParameter('queued', RecipientState::Queued)
            ->getArrayResult();
        $mailIds = array_map(static fn(array $row): int => (int) $row['mailMessageId'], $rows);

        return $this->entityManager->getConnection()->transactional(function () use ($id, $mailIds): bool {
            // This has to be the first statement: only one of two parallel stops changes the row.
            $changed = $this->entityManager->createQuery('UPDATE ' . Mailing::class . ' m SET m.state = :stopped, m.finishedAt = :now WHERE m.id = :id AND m.state = :sending')
                ->setParameter('stopped', MailingState::Stopped)
                ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE)
                ->setParameter('id', $id)
                ->setParameter('sending', MailingState::Sending)
                ->execute();
            if ($changed === 0) {
                return false;
            }
            $this->mail->cancel($mailIds);
            $this->entityManager->createQuery('UPDATE ' . Recipient::class . ' r SET r.state = :unsent, r.mailMessageId = NULL WHERE r.mailing = :id AND r.state = :queued AND r.mailMessageId IS NOT NULL AND NOT EXISTS (SELECT m.id FROM ' . MailMessage::class . ' m WHERE m.id = r.mailMessageId)')
                ->setParameter('unsent', RecipientState::Unsent)
                ->setParameter('id', $id)
                ->setParameter('queued', RecipientState::Queued)
                ->execute();

            return true;
        });
    }

    /**
     * Removes a done or stopped mailing with its recipients (they cascade) and its mails in the outbox.
     *
     * @return bool false: the mailing is in another state or gone
     */
    public function delete(int $id): bool
    {
        // Read before the transaction, as in stop(): a select inside it opens the snapshot of MariaDB,
        // and a row the background work changes afterwards would make the delete fail with error 1020.
        // The mail ids of a done or stopped mailing are all committed and do not change any more.
        $mailing = $this->entityManager->find(Mailing::class, $id);
        if ($mailing === null || !in_array($mailing->getState(), self::ENDED, true)) {
            return false;
        }
        /** @var list<array{mailMessageId: int}> $rows */
        $rows = $this->entityManager->createQuery('SELECT r.mailMessageId FROM ' . Recipient::class . ' r WHERE r.mailing = :id AND r.mailMessageId IS NOT NULL')
            ->setParameter('id', $id)
            ->getArrayResult();
        $mailIds = array_map(static fn(array $row): int => (int) $row['mailMessageId'], $rows);
        $fileIds = $this->fileIds($id);

        $deleted = $this->entityManager->getConnection()->transactional(function () use ($id, $mailIds): bool {
            // This has to be the first statement: only one of two parallel deletions changes the row.
            $changed = $this->entityManager->createQuery('DELETE ' . Mailing::class . ' m WHERE m.id = :id AND m.state IN (:ended)')
                ->setParameter('id', $id)
                ->setParameter('ended', self::ENDED)
                ->execute();
            if ($changed === 0) {
                return false;
            }
            $this->mail->forget($mailIds);

            return true;
        });
        if ($deleted) {
            $this->entityManager->clear();
            $this->deleteFiles($fileIds);
        }

        return $deleted;
    }

    /** @return list<int> */
    private function fileIds(int $mailingId): array
    {
        /** @var list<array{id: int|string}> $rows */
        $rows = $this->entityManager->createQuery('SELECT IDENTITY(a.file) AS id FROM ' . MailingAttachment::class . ' a WHERE a.mailing = :id ORDER BY id')
            ->setParameter('id', $mailingId)
            ->getArrayResult();

        return array_map(static fn(array $row): int => (int) $row['id'], $rows);
    }

    /**
     * After the commit that removed the references.
     *
     * @param list<int> $ids
     */
    private function deleteFiles(array $ids): void
    {
        foreach ($ids as $id) {
            $this->files->delete($id);
        }
    }

    /** The key of who acts. */
    private function author(): string
    {
        return ($this->actor->principal() ?? throw new LogicException('A draft needs someone who acts.'))->key();
    }
}
