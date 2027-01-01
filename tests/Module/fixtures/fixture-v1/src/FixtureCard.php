<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Fixture\Form\GreetingType;
use Vereinshafen\Settings\Api\SettingsCardInterface;
use Vereinshafen\Settings\Settings;

final readonly class FixtureCard implements SettingsCardInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function name(): string
    {
        return 'fixture';
    }

    public function title(): TranslatableMessage
    {
        return new TranslatableMessage('card.title', domain: 'fixture');
    }

    public function formType(): string
    {
        return GreetingType::class;
    }

    public function load(): array
    {
        return ['greeting' => $this->settings->get('fixture.greeting')];
    }

    public function save(array|object $data): void
    {
        assert(is_array($data));
        $this->settings->set('fixture.greeting', $data['greeting']);
    }
}
