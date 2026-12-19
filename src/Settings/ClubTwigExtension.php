<?php

namespace Vereinshafen\Core\Settings;

use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/** Makes the club name available to the layouts as `club_name`. */
final class ClubTwigExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function getGlobals(): array
    {
        $name = $this->settings->get('club.name');

        return ['club_name' => is_string($name) && $name !== '' ? $name : null];
    }
}
