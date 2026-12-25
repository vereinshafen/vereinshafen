<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\Settings\SecretUnreadableException;

/** Claims one queued row, sends it and stores the outcome. */
#[Autoconfigure(public: true)]
final class MailSender
{
    public const int MAX_ATTEMPTS = 3;
    private const int REASON_LENGTH = 1000;
    /** Seconds to wait after the first and the second attempt. */
    private const array DELAYS = [1 => 300, 2 => 1800];

    private ?MailSettings $settings = null;
    private ?TransportInterface $transport = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly MailSettingsStore $store,
        private readonly MailTransportFactoryInterface $transports,
        private readonly MailService $mails,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $bus,
        private readonly FileStorage $files,
        private readonly MailQuota $quota,
        private readonly MailComposer $composer,
    ) {
    }

    /**
     * Without $retry a mail that could not be handed over is failed at once.
     *
     * @return MailState|null Sent, Failed, Queued (tried again later, or beyond the limit), Sending (unclear); null: the row is not queued (taken by another process, sent, gone)
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (a part of sending a mail)
    public function deliver(int $id, bool $retry = true): ?MailState
    {
        $limit = $this->store->limit();
        $place = null;
        if ($limit !== null) {
            $place = $this->quota->take($limit);
            if ($place === null) {
                // Beyond the limit: the row stays queued with its attempts, and the message comes again with the next period.
                if ($this->connection->fetchOne('SELECT 1 FROM core__mail_message WHERE id = ? AND state = ?', [$id, MailState::Queued->value]) === false) {
                    return null;
                }
                $this->bus->dispatch(new SendMail($id), [new DelayStamp(($this->quota->waitSeconds($limit) ?? 1) * 1000)]);

                return MailState::Queued;
            }
        }
        $outcome = $this->process($id, $retry);
        if ($place !== null && $outcome['give']) {
            $this->quota->give($place);
        }

        return $outcome['state'];
    }

    /** @return array{state: MailState|null, give: bool} give: the place was not used, the server never took the mail */
    private function process(int $id, bool $retry): array
    {
        // The claim is committed before the server is contacted; a second delivery finds the row taken.
        $claimed = $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, attempts = attempts + 1, claimed_at = ? WHERE id = ? AND state = ?',
            [MailState::Sending->value, self::now(), $id, MailState::Queued->value]
        );
        if ($claimed === 0) {
            return ['state' => null, 'give' => true];
        }
        $row = $this->connection->fetchAssociative('SELECT recipient, subject, body, html, frame, reference FROM core__mail_message WHERE id = ?', [$id]);
        if ($row === false) {
            return ['state' => null, 'give' => true];
        }
        $reference = $row['reference'] === null ? null : (string) $row['reference'];

        try {
            $settings = $this->store->load();
            if ($settings === null) {
                $this->fail($id, $reference, $this->translator->trans('mail.error.no_settings', [], 'core'));

                return ['state' => MailState::Failed, 'give' => true];
            }
        } catch (SecretUnreadableException) {
            $this->fail($id, $reference, $this->translator->trans('mail.error.password_unreadable', [], 'core'));

            return ['state' => MailState::Failed, 'give' => true];
        }

        $streams = [];
        try {
            $email = (new Email())
                ->from(new Address($settings->fromAddress, $settings->fromName))
                ->to(MailAddress::fromString((string) $row['recipient'])->toMime())
                ->subject((string) $row['subject']);
            $body = (string) $row['body'];
            $frame = null;
            if ($row['frame'] !== null) {
                /** @var array{head: string, foot: string} $stored */
                $stored = json_decode((string) $row['frame'], true, 512, JSON_THROW_ON_ERROR);
                $frame = new MailFrame($stored['head'], $stored['foot']);
            }
            $this->composer->compose($email, $row['html'] === null ? MailHtml::fromText($body) : (string) $row['html'], $body, $frame);
            $attached = $this->connection->fetchAllAssociative(
                'SELECT f.id, f.original_name, f.mime_type FROM core__mail_attachment a JOIN core__file f ON f.id = a.file_id WHERE a.message_id = ? ORDER BY f.id',
                [$id]
            );
            foreach ($attached as $file) {
                try {
                    $stream = $this->files->open((int) $file['id']);
                } catch (FileUnavailableException) {
                    $this->fail($id, $reference, $this->translator->trans('mail.error.file_unavailable', ['%name%' => $file['original_name']], 'core'));

                    return ['state' => MailState::Failed, 'give' => true];
                }
                $streams[] = $stream;
                $type = (string) $file['mime_type'];
                $email->attach($stream, (string) $file['original_name'], preg_match('~^(message|multipart)/~i', $type) === 1 ? 'application/octet-stream' : $type);
            }
            $this->transportFor($settings)->send($email);
        } catch (UnclearDeliveryException $exception) {
            // The server may have taken the mail: it is not sent again by itself.
            $this->connection->executeStatement(
                'UPDATE core__mail_message SET error = ? WHERE id = ? AND state = ?',
                [self::reason($exception->getMessage()), $id, MailState::Sending->value]
            );

            return ['state' => MailState::Sending, 'give' => false];
        } catch (TransportExceptionInterface $exception) {
            // Never getDebug(): it holds the dialogue with the server, the password included.
            $reason = $exception->getMessage();
            $notTaken = $exception->getCode() < 500;
            if ($notTaken && $retry && $this->queueAgain($id, $reason)) {
                return ['state' => MailState::Queued, 'give' => true];
            }
            $this->fail($id, $reference, $reason);

            return ['state' => MailState::Failed, 'give' => $notTaken];
        } catch (Throwable) {
            $this->transport = null;
            $this->settings = null;
            $this->fail($id, $reference, $this->translator->trans('mail.error.unexpected', [], 'core'));

            return ['state' => MailState::Failed, 'give' => false];
        } finally {
            foreach ($streams as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, error = NULL, sent_at = ? WHERE id = ?',
            [MailState::Sent->value, self::now(), $id]
        );
        $this->mails->notify($id, $reference, MailState::Sent);

        return ['state' => MailState::Sent, 'give' => false];
    }

    private function transportFor(MailSettings $settings): TransportInterface
    {
        if ($this->transport === null || $this->settings != $settings) {
            $this->transport = $this->transports->create($settings);
            $this->settings = $settings;
        }

        return $this->transport;
    }

    /** @return bool false: no attempt is left, or the mail was cancelled meanwhile */
    private function queueAgain(int $id, string $reason): bool
    {
        $attempts = (int) $this->connection->fetchOne('SELECT attempts FROM core__mail_message WHERE id = ?', [$id]);
        $delay = self::DELAYS[$attempts] ?? null;
        if ($delay === null) {
            return false;
        }

        return $this->connection->transactional(function () use ($id, $reason, $delay): bool {
            $rows = $this->connection->executeStatement(
                'UPDATE core__mail_message SET state = ?, error = ?, claimed_at = NULL WHERE id = ? AND state = ? AND attempts < ?',
                [MailState::Queued->value, self::reason($reason), $id, MailState::Sending->value, self::MAX_ATTEMPTS]
            );
            if ($rows === 0) {
                return false;
            }
            $this->bus->dispatch(new SendMail($id), [new DelayStamp($delay * 1000)]);

            return true;
        });
    }

    private static function reason(string $reason): string
    {
        return mb_substr($reason, 0, self::REASON_LENGTH);
    }

    private function fail(int $id, ?string $reference, string $reason): void
    {
        $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, error = ? WHERE id = ?',
            [MailState::Failed->value, self::reason($reason), $id]
        );
        $this->mails->notify($id, $reference, MailState::Failed);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
