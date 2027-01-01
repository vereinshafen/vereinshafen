<?php

namespace Vereinshafen\Settings;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Settings\Api\SettingsCardInterface;
use Vereinshafen\Settings\Form\ClubType;

#[AsTaggedItem(priority: 1000)]
final readonly class ClubCard implements SettingsCardInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function name(): string
    {
        return 'club';
    }

    public function title(): TranslatableMessage
    {
        return new TranslatableMessage('settings.club.title');
    }

    public function formType(): string
    {
        return ClubType::class;
    }

    public function load(): array
    {
        return ['name' => $this->settings->get('app.club_name')];
    }

    public function save(array|object $data): void
    {
        assert(is_array($data));
        $this->settings->set('app.club_name', $data['name']);
    }
}
