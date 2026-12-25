<?php

namespace Vereinshafen\Core\Tests\Linter;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * A Twig function of the project declared safe for HTML that the list of the template check does not name,
 * planted for the proof that the check reports it.
 */
final class PlantedSafeExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('planted_html', $this->plantedHtml(...), ['is_safe' => ['html']])];
    }

    public function plantedHtml(string $text): string
    {
        return '<b>' . $text . '</b>';
    }
}
