<?php

namespace Vereinshafen\Core\Icon;

use InvalidArgumentException;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * icon(): the SVG of a core icon ("search") or of a Twig path ("@Example/icons/x.svg"), the same rule as
 * MenuItem::$icon. $class is added to the class attribute. The only place that outputs an icon unescaped.
 */
final class IconTwigExtension extends AbstractExtension
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('icon', $this->icon(...), ['is_safe' => ['html']])];
    }

    public function icon(string $name, ?string $class = null): string
    {
        if (!str_contains($name, '@') && preg_match('/^[a-z0-9-]+$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is no icon name.', $name));
        }
        $path = str_contains($name, '@') ? $name : '@Icons/' . $name . '.svg';
        $svg = $this->twig->getLoader()->getSourceContext($path)->getCode();

        return $class === null ? $svg : str_replace('class="icon', 'class="icon ' . htmlspecialchars($class, ENT_QUOTES), $svg);
    }
}
