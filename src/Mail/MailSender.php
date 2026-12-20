<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Vereinshafen\Core\Settings\SecretUnreadableException;

/** Claims one queued row, sends it and stores the outcome. */
#[Autoconfigure(public: true)]
final class MailSender
{
    private const int REASON_LENGTH = 1000;

    private ?MailSettings $settings = null;
    private ?TransportInterface $transport = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly MailSettingsStore $store,
        private readonly MailTransportFactoryInterface $transports,
        private readonly MailService $mails,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return MailState|null Sent or Failed; null: the row is not queued (taken by another process, sent, gone) */
    public function deliver(int $id): ?MailState
    {
        // The claim is committed before the server is contacted; a second delivery finds the row taken.
        $claimed = $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, attempts = attempts + 1, claimed_at = ? WHERE id = ? AND state = ?',
            [MailState::Sending->value, self::now(), $id, MailState::Queued->value]
        );
        if ($claimed === 0) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT recipient, subject, body, reference FROM core__mail_message WHERE id = ?', [$id]);
        if ($row === false) {
            return null;
        }
        $reference = $row['reference'] === null ? null : (string) $row['reference'];

        try {
            $settings = $this->store->load();
            if ($settings === null) {
                $this->fail($id, $reference, $this->translator->trans('mail.error.no_settings', [], 'core'));

                return MailState::Failed;
            }
        } catch (SecretUnreadableException) {
            $this->fail($id, $reference, $this->translator->trans('mail.error.password_unreadable', [], 'core'));

            return MailState::Failed;
        }

        try {
            $email = (new Email())
                ->from(new Address($settings->fromAddress, $settings->fromName))
                ->to(MailAddress::fromString((string) $row['recipient'])->toMime())
                ->subject((string) $row['subject'])
                ->text((string) $row['body']);
            $this->transportFor($settings)->send($email);
        } catch (Throwable $exception) {
            // Never getDebug(): it holds the dialogue with the server, the password included.
            $this->fail($id, $reference, $exception->getMessage());

            return MailState::Failed;
        }

        $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, error = NULL, sent_at = ? WHERE id = ?',
            [MailState::Sent->value, self::now(), $id]
        );
        $this->mails->notify($id, $reference, MailState::Sent);

        return MailState::Sent;
    }

    private function transportFor(MailSettings $settings): TransportInterface
    {
        if ($this->transport === null || $this->settings != $settings) {
            $this->transport = $this->transports->create($settings);
            $this->settings = $settings;
        }

        return $this->transport;
    }

    private function fail(int $id, ?string $reference, string $reason): void
    {
        $this->connection->executeStatement(
            'UPDATE core__mail_message SET state = ?, error = ? WHERE id = ?',
            [MailState::Failed->value, mb_substr($reason, 0, self::REASON_LENGTH), $id]
        );
        $this->mails->notify($id, $reference, MailState::Failed);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
