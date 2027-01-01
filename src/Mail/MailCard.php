<?php

namespace Vereinshafen\Mail;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Mail\Form\MailSettingsType;
use Vereinshafen\Mail\Model\MailSettings;
use Vereinshafen\Settings\Api\SettingsCardInterface;

#[AsTaggedItem(priority: 900)]
final readonly class MailCard implements SettingsCardInterface
{
    public function __construct(private Mailer $mailer)
    {
    }

    public function name(): string
    {
        return 'mail';
    }

    public function title(): TranslatableMessage
    {
        return new TranslatableMessage('mail.title');
    }

    public function formType(): string
    {
        return MailSettingsType::class;
    }

    public function load(): MailSettings
    {
        return $this->mailer->settings();
    }

    public function save(array|object $data): void
    {
        assert($data instanceof MailSettings);
        $this->mailer->saveSettings($data);
    }
}
