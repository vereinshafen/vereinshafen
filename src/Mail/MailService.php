<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;
use Vereinshafen\Core\Access\Actor;

/** Every mail of the application is written to the outbox here and sent by the background work. */
#[Autoconfigure(public: true)]
final readonly class MailService
{
    public const int SUBJECT_LENGTH = 255;

    public function __construct(
        private Connection $connection,
        private MessageBusInterface $bus,
        private MailTemplates $templates,
        private MailHtml $html,
        private MailComposer $composer,
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
        private Actor $actor,
    ) {
    }

    /**
     * @param array<string, string> $values      one per placeholder of the template
     * @param list<int>             $attachments ids in FileStorage
     *
     * @return int the id of the row
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function sendTemplate(string $key, MailAddress $to, array $values, ?string $reference = null, array $attachments = []): int
    {
        [$subject, $body] = $this->templates->render($key, $values);

        $html = $this->html->sanitize($body);

        return $this->store($to, $subject, $html, $this->html->toText($html), $reference, $attachments, $this->templates->isConfidential($key) ? ['confidential' => true] : []);
    }

    /**
     * @param list<int> $attachments ids in FileStorage
     *
     * @return int the id of the row
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function sendHtml(MailAddress $to, string $subject, string $htmlBody, ?string $reference = null, array $attachments = []): int
    {
        $html = $this->html->sanitize($htmlBody);

        return $this->store($to, $subject, $html, $this->html->toText($html), $reference, $attachments);
    }

    /**
     * The finished HTML of a mail for a sandboxed frame; the placeholder names stand for their values.
     * The frame is the unsaved one when given; the logo is the saved one.
     */
    public function preview(string $subject, string $htmlBody, ?MailFrame $frame = null): string
    {
        $html = $this->html->sanitize($htmlBody);
        $names = MailHtml::placeholderNames($html);
        $values = array_combine($names, array_map(static fn(string $name): string => '{{' . $name . '}}', $names));

        return $this->composer->html($this->html->fill($html, $values), $frame, $this->composer->logoDataUrl());
    }

    /**
     * Queues a test mail with the placeholder names as values; it counts towards the limit.
     * The unsaved frame is kept with the row.
     *
     * @param list<int> $attachments ids in FileStorage
     *
     * @return int the id of the row
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function sendTest(MailAddress $to, string $subject, string $htmlBody, array $attachments = [], ?MailFrame $frame = null): int
    {
        $html = $this->html->sanitize($htmlBody);
        $names = MailHtml::placeholderNames($html);
        $values = array_combine($names, array_map(static fn(string $name): string => '{{' . $name . '}}', $names));
        $html = $this->html->fill($html, $values);
        $json = $frame === null ? null : json_encode(['head' => $frame->head, 'foot' => $frame->foot], JSON_THROW_ON_ERROR);

        return $this->store($to, $subject, $html, $this->html->toText($html), null, $attachments, ['test' => true, 'frame' => $json]);
    }

    /**
     * @param list<int> $attachments ids in FileStorage
     *
     * @return int the id of the row
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function send(MailAddress $to, string $subject, string $textBody, ?string $reference = null, array $attachments = []): int
    {
        return $this->store($to, $subject, MailHtml::fromText($textBody), $textBody, $reference, $attachments);
    }

    /**
     * @param list<int>                    $attachments
     * @param array<literal-string, mixed> $extra       further columns of the row
     */
    private function store(MailAddress $to, string $subject, string $html, string $textBody, ?string $reference, array $attachments, array $extra = []): int
    {
        $subject = trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $subject));
        $subject = mb_substr($subject, 0, self::SUBJECT_LENGTH);

        // The row and the message are committed together; nothing of the caller is flushed.
        return $this->connection->transactional(function () use ($to, $subject, $html, $textBody, $reference, $attachments, $extra): int {
            $this->connection->insert('core__mail_message', [
                'recipient' => $to->toString(),
                'subject' => $subject,
                'html' => $html,
                'body' => $textBody,
                'state' => MailState::Queued->value,
                'attempts' => 0,
                'reference' => $reference,
                'created_at' => self::now()->format('Y-m-d H:i:s'),
            ] + $extra);
            $id = (int) $this->connection->lastInsertId();
            foreach (array_unique($attachments) as $fileId) {
                $this->connection->insert('core__mail_attachment', ['message_id' => $id, 'file_id' => $fileId]);
            }
            $this->bus->dispatch(new SendMail($id));

            return $id;
        });
    }

    /**
     * Deletes the rows in every state; a mail on its way is not recalled, but the sender only updates by id afterwards.
     *
     * @param list<int> $ids
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function forget(array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->connection->executeStatement('DELETE FROM core__mail_message WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
        }
    }

    /**
     * Deletes the queued rows; a row in `sending` gets no further automatic attempt.
     *
     * @param list<int> $ids
     *
     * @return int the deleted rows
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function cancel(array $ids): int
    {
        $deleted = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $deleted += (int) $this->connection->executeStatement('DELETE FROM core__mail_message WHERE state = ? AND id IN (?)', [MailState::Queued->value, $chunk], [ParameterType::STRING, ArrayParameterType::INTEGER]);
            $this->connection->executeStatement(
                'UPDATE core__mail_message SET attempts = ? WHERE state = ? AND id IN (?)',
                [MailSender::MAX_ATTEMPTS, MailState::Sending->value, $chunk],
                [ParameterType::INTEGER, ParameterType::STRING, ArrayParameterType::INTEGER]
            );
        }

        return $deleted;
    }

    /**
     * Deletes every mail to the address, whatever its state, reference or case.
     *
     * @param list<string> $keepNames a mail naming one of these people stays; a mail without a name goes
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (sending, cancelling and forgetting mails stay without a check (ARCHITECTURE.md Overview))
    public function forgetAddress(string $address, array $keepNames = []): void
    {
        $wanted = mb_strtolower(trim($address));
        if ($wanted === '') {
            return;
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, recipient FROM core__mail_message WHERE LOWER(recipient) LIKE ? ESCAPE '!'",
            ['%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $wanted) . '%']
        );
        $keepNames = array_map(static fn(string $name): string => (new MailAddress($address, $name))->name, $keepNames);
        $ids = [];
        foreach ($rows as $row) {
            try {
                $to = MailAddress::fromString((string) $row['recipient']);
            } catch (InvalidMailAddressException) {
                continue;
            }
            if (mb_strtolower($to->address) === $wanted && !in_array($to->name, $keepNames, true)) {
                $ids[] = (int) $row['id'];
            }
        }
        $this->forget($ids);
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
        $this->actor->require('core.mail.manage');

        return $this->retryRow($id, true);
    }

    private function retryRow(int $id, bool $stuckToo): bool
    {
        $row = $this->connection->fetchAssociative('SELECT reference FROM core__mail_message WHERE id = ?', [$id]);
        if ($row === false) {
            throw new MailNotFoundException($id);
        }

        $changed = $this->connection->transactional(function () use ($id, $stuckToo): bool {
            $cutOff = self::now()->modify('-' . MailMessage::STUCK_SECONDS . ' seconds')->format('Y-m-d H:i:s');
            $condition = 'state = ?';
            $params = [MailState::Queued->value, $id, MailState::Failed->value];
            if ($stuckToo) {
                $condition .= ' OR (state = ? AND claimed_at < ?)';
                array_push($params, MailState::Sending->value, $cutOff);
            }
            $rows = $this->connection->executeStatement(
                'UPDATE core__mail_message SET state = ?, error = NULL, claimed_at = NULL, attempts = 0 WHERE id = ? AND (' . $condition . ')',
                $params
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

    /**
     * Queues all failed mails again, not the stuck ones.
     *
     * @return int how many
     */
    public function retryFailed(): int
    {
        $this->actor->require('core.mail.manage');
        $ids = $this->connection->fetchFirstColumn('SELECT id FROM core__mail_message WHERE state = ?', [MailState::Failed->value]);
        $count = 0;
        foreach ($ids as $id) {
            try {
                $count += $this->retryRow((int) $id, false) ? 1 : 0;
            } catch (MailNotFoundException) {
            }
        }

        return $count;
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
