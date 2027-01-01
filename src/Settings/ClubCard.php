<?php

namespace Vereinshafen\Settings;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Settings\Api\SettingsCardInterface;
use Vereinshafen\Settings\Form\ClubType;

#[AsTaggedItem(priority: 10)]
final readonly class ClubCard implements SettingsCardInterface
{
    public function __construct(private ClubName $clubName)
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
        return ['name' => $this->clubName->get()];
    }

    public function save(array|object $data): void
    {
        assert(is_array($data));
        $this->clubName->set($data['name']);
    }
}
