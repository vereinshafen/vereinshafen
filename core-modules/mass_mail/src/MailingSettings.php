<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Validation\InputRules;

/** The settings of the module: how long ended mass mails are kept. */
#[Autoconfigure(public: true)]
final readonly class MailingSettings
{
    public function __construct(private Settings $settings, private Actor $actor, private InputRules $rules)
    {
    }

    /** @return int|null null: never saved, empty or 0, mass mails are kept */
    public function keepDays(): ?int
    {
        $days = $this->settings->get('mass_mail.keep_days');

        return is_int($days) && $days > 0 ? $days : null;
    }

    /**
     * keep_days: Range(min: 0, max: 3650). MailingSettingsType takes it from here.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return ['keep_days' => [new Assert\Range(min: 0, max: 3650)]];
    }

    public function saveKeepDays(?int $days): void
    {
        $this->actor->require(MassMailModule::CONFIGURE);
        $this->rules->check(['keep_days' => [$days, self::constraints()['keep_days']]]);
        $this->settings->set('mass_mail.keep_days', $days);
    }
}
