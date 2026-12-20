<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/** Every mail of the application is written to the outbox here and sent by the background work. */
#[Autoconfigure(public: true)]
final readonly class MailService
{
    public const int SUBJECT_LENGTH = 255;

    public function __construct(
        private Connection $connection,
        private MessageBusInterface $bus,
        private MailTemplates $templates,
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, string> $values one per placeholder of the template
     *
     * @return int the id of the row
     */
    public function sendTemplate(string $key, MailAddress $to, array $values, ?string $reference = null): int
    {
        [$subject, $body] = $this->templates->render($key, $values);

        return $this->send($to, $subject, $body, $reference);
    }

    /** @return int the id of the row */
    public function send(MailAddress $to, string $subject, string $textBody, ?string $reference = null): int
    {
        $subject = trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $subject));
        $subject = mb_substr($subject, 0, self::SUBJECT_LENGTH);

        // The row and the message are committed together; nothing of the caller is flushed.
        return $this->connection->transactional(function () use ($to, $subject, $textBody, $reference): int {
            $this->connection->insert('core__mail_message', [
                'recipient' => $to->toMime()->toString(),
                'subject' => $subject,
                'body' => $textBody,
                'state' => MailState::Queued->value,
                'attempts' => 0,
                'reference' => $reference,
                'created_at' => self::now()->format('Y-m-d H:i:s'),
            ]);
            $id = (int) $this->connection->lastInsertId();
            $this->bus->dispatch(new SendMail($id));

            return $id;
        });
    }

    /**
     * Queues a failed or stuck mail again.
     *
     * @return bool false when the mail is in another state, or may still be on its way
     *
     * @throws MailNotFoundException
     */
    public function retry(int $id): bool
    {
        $row = $this->connection->fetchAssociative('SELECT reference FROM core__mail_message WHERE id = ?', [$id]);
        if ($row === false) {
            throw new MailNotFoundException($id);
        }

        $changed = $this->connection->transactional(function () use ($id): bool {
            $cutOff = self::now()->modify('-' . MailMessage::STUCK_SECONDS . ' seconds')->format('Y-m-d H:i:s');
            $rows = $this->connection->executeStatement(
                'UPDATE core__mail_message SET state = ?, error = NULL, claimed_at = NULL'
                . ' WHERE id = ? AND (state = ? OR (state = ? AND claimed_at < ?))',
                [MailState::Queued->value, $id, MailState::Failed->value, MailState::Sending->value, $cutOff]
            );
            if ($rows === 0) {
                return false;
            }
            $this->bus->dispatch(new SendMail($id));

            return true;
        });
        if ($changed) {
            $this->notify($id, $row['reference'] === null ? null : (string) $row['reference'], MailState::Queued);
        }

        return $changed;
    }

    /** A listener that throws is logged and changes nothing. */
    public function notify(int $id, ?string $reference, MailState $state): void
    {
        try {
            $this->dispatcher->dispatch(new MailStateChanged($id, $reference, $state));
        } catch (Throwable $exception) {
            $this->logger->error('A listener of the mail {id} failed: {message}', ['id' => $id, 'message' => $exception->getMessage(), 'exception' => $exception]);
        }
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
