<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Settings\SecretUnreadableException;
use Vereinshafen\Core\Settings\Settings;

#[Autoconfigure(public: true)]
final class MailSettingsStore
{
    public const int DEFAULT_KEEP_SENT_DAYS = 90;

    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * @return MailSettings|null null: no host or sender address stored
     *
     * @throws SecretUnreadableException
     */
    public function load(): ?MailSettings
    {
        $settings = $this->loadWithoutPassword();
        if ($settings === null || $settings->user === '') {
            return $settings;
        }

        return new MailSettings(
            $settings->host,
            $settings->port,
            $settings->encryption,
            $settings->user,
            (string) $this->settings->get('mail.password', ''),
            $settings->fromAddress,
            $settings->fromName,
            $settings->verifyCertificate,
        );
    }

    public function loadWithoutPassword(): ?MailSettings
    {
        $host = (string) $this->settings->get('mail.host', '');
        $from = (string) $this->settings->get('mail.from_address', '');
        if ($host === '' || $from === '') {
            return null;
        }

        return new MailSettings(
            $host,
            (int) $this->settings->get('mail.port'),
            MailEncryption::from((string) $this->settings->get('mail.encryption')),
            (string) $this->settings->get('mail.user', ''),
            '',
            $from,
            (string) $this->settings->get('mail.from_name', ''),
            (bool) $this->settings->get('mail.verify_certificate', true),
        );
    }

    /** With $keepPassword the password in $settings is ignored; an empty user name removes the stored one. */
    public function save(MailSettings $settings, bool $keepPassword): void
    {
        $this->settings->set('mail.host', $settings->host);
        $this->settings->set('mail.port', $settings->port);
        $this->settings->set('mail.encryption', $settings->encryption->value);
        $this->settings->set('mail.user', $settings->user);
        $this->settings->set('mail.from_address', $settings->fromAddress);
        $this->settings->set('mail.from_name', $settings->fromName);
        $this->settings->set('mail.verify_certificate', $settings->verifyCertificate);
        if ($settings->user === '') {
            $this->settings->set('mail.password', '', true);
        } elseif (!$keepPassword) {
            $this->settings->set('mail.password', $settings->password, true);
        }
    }

    public function limit(): ?MailLimit
    {
        $count = $this->settings->get('mail.limit_count');
        $period = MailLimitPeriod::tryFrom((string) $this->settings->get('mail.limit_period'));

        return is_int($count) && $count > 0 && $period !== null ? new MailLimit($count, $period) : null;
    }

    public function saveLimit(?MailLimit $limit): void
    {
        $this->settings->set('mail.limit_count', $limit?->count);
        $this->settings->set('mail.limit_period', $limit?->period->value);
    }

    /** Days a mail stays in the outbox after it was sent; 90 until saved, null (or 0) for ever. */
    public function keepSentDays(): ?int
    {
        $days = $this->settings->get('mail.keep_sent_days', self::DEFAULT_KEEP_SENT_DAYS);

        return is_int($days) ? $days : null;
    }

    public function saveKeepSentDays(?int $days): void
    {
        $this->settings->set('mail.keep_sent_days', $days);
    }
}
