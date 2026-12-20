<?php

namespace Vereinshafen\MassMail;

use Vereinshafen\Core\Settings\Settings;

/** The settings of the module: how long ended mass mails are kept. */
final readonly class MailingSettings
{
    public function __construct(private Settings $settings)
    {
    }

    /** @return int|null null: never saved, empty or 0, mass mails are kept */
    public function keepDays(): ?int
    {
        $days = $this->settings->get('mass_mail.keep_days');

        return is_int($days) && $days > 0 ? $days : null;
    }

    public function saveKeepDays(?int $days): void
    {
        $this->settings->set('mass_mail.keep_days', $days);
    }
}
