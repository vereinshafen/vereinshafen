<?php

namespace Vereinshafen\Settings;

use Twig\Attribute\AsTwigFunction;

/** The name of the club, kept as the setting "app.club_name". */
final readonly class ClubName
{
    public function __construct(private Settings $settings)
    {
    }

    #[AsTwigFunction('club_name')]
    public function get(): ?string
    {
        return $this->settings->get('app.club_name');
    }

    public function set(string $name): void
    {
        $this->settings->set('app.club_name', $name);
    }
}
