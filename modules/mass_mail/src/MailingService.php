<?php

namespace Vereinshafen\MassMail;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Members\Member\Member;

#[Autoconfigure(public: true)]
final class MailingService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RecipientFinder $finder,
        private readonly MailService $mail,
    ) {
    }

    /**
     * Changes the draft with this id; creates a new one when $id is null, unknown or no longer a draft.
     *
     * @return int its id
     */
    public function saveDraft(?int $id, string $subject, string $body, RecipientSelection $selection, string $createdBy): int
    {
        // Conditional in the database: a send that is running holds the row and wins.
        if ($id !== null) {
            $changed = $this->entityManager->createQuery('UPDATE ' . Mailing::class . ' m SET m.subject = :subject, m.body = :body, m.filter = :filter WHERE m.id = :id AND m.state = :draft')
                ->setParameter('subject', $subject)
                ->setParameter('body', $body)
                ->setParameter('filter', $selection->toArray(), Types::JSON)
                ->setParameter('id', $id)
                ->setParameter('draft', MailingState::Draft)
                ->execute();
            if ($changed > 0) {
                $loaded = $this->entityManager->getUnitOfWork()->tryGetById($id, Mailing::class);
                if ($loaded instanceof Mailing) {
                    $this->entityManager->refresh($loaded);
                }

                return $id;
            }
        }
        $mailing = new Mailing($subject, $body, $selection, $createdBy);
        $this->entityManager->persist($mailing);
        $this->entityManager->flush();

        return (int) $mailing->getId();
    }

    /** @return bool false: there is no such draft */
    public function deleteDraft(int $id): bool
    {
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
                $recipient->setMailMessageId($this->mail->send(
                    new MailAddress($view->email, $recipient->getName() ?? ''),
                    Placeholders::render($mailing->getSubject(), $view),
                    Placeholders::render($mailing->getBody(), $view),
                    'mass_mail:' . $recipient->getId()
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
}
