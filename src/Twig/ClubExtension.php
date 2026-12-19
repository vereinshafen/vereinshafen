<?php

namespace Vereinshafen\Core\Twig;

use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Vereinshafen\Core\Settings\Settings;

/** Makes the club name available to the layouts as `club_name`. */
final class ClubExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function getGlobals(): array
    {
        $name = $this->settings->get('club.name');

        return ['club_name' => \is_string($name) && '' !== $name ? $name : null];
    }
}
