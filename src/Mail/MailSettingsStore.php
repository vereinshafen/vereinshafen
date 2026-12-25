<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Settings\SecretUnreadableException;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

#[Autoconfigure(public: true)]
final class MailSettingsStore
{
    public const int DEFAULT_KEEP_SENT_DAYS = 90;

    public function __construct(
        private readonly Settings $settings,
        private readonly Actor $actor,
        private readonly InputRules $rules,
    ) {
    }

    /**
     * The rules of the settings form, by its field names; fresh instances per call.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return [
            'host' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            'port' => [new Assert\NotBlank(), new Assert\Range(min: 1, max: 65535)],
            'from_address' => [new Assert\NotBlank(), new Assert\Email()],
            'from_name' => [new Assert\Length(max: 255)],
            'limit_count' => [new Assert\Range(min: 1, max: 1000000)],
            'keep_sent_days' => [new Assert\Range(min: 0, max: 3650)],
        ];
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
    /** @throws InputRefusedException */
    public function save(MailSettings $settings, bool $keepPassword): void
    {
        $this->actor->require('core.mail.manage');
        $rules = self::constraints();
        $this->rules->check([
            'host' => [$settings->host, $rules['host']],
            'port' => [$settings->port, $rules['port']],
            'from_address' => [$settings->fromAddress, $rules['from_address']],
            'from_name' => [$settings->fromName, $rules['from_name']],
        ]);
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

    /** @throws InputRefusedException */
    public function saveLimit(?MailLimit $limit): void
    {
        $this->actor->require('core.mail.manage');
        if ($limit !== null) {
            $this->rules->check(['limit_count' => [$limit->count, self::constraints()['limit_count']]]);
        }
        $this->settings->set('mail.limit_count', $limit?->count);
        $this->settings->set('mail.limit_period', $limit?->period->value);
    }

    /** Days a mail stays in the outbox after it was sent; 90 until saved, null (or 0) for ever. */
    public function keepSentDays(): ?int
    {
        $days = $this->settings->get('mail.keep_sent_days', self::DEFAULT_KEEP_SENT_DAYS);

        return is_int($days) ? $days : null;
    }

    /** @throws InputRefusedException */
    public function saveKeepSentDays(?int $days): void
    {
        $this->actor->require('core.mail.manage');
        if ($days !== null) {
            $this->rules->check(['keep_sent_days' => [$days, self::constraints()['keep_sent_days']]]);
        }
        $this->settings->set('mail.keep_sent_days', $days);
    }
}
