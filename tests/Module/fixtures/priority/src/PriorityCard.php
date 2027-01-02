<?php

namespace Vereinshafen\Priority;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Priority\Form\NoteType;
use Vereinshafen\Settings\Api\SettingsCardInterface;
use Vereinshafen\Settings\Settings;

#[AsTaggedItem(priority: 950)]
final readonly class PriorityCard implements SettingsCardInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function name(): string
    {
        return 'priority';
    }

    public function title(): TranslatableMessage
    {
        return new TranslatableMessage('card.title', domain: 'priority');
    }

    public function formType(): string
    {
        return NoteType::class;
    }

    public function load(): array
    {
        return ['note' => $this->settings->get('priority.note')];
    }

    public function save(array|object $data): void
    {
        assert(is_array($data));
        $this->settings->set('priority.note', $data['note']);
    }
}
