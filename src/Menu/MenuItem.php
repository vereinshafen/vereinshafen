<?php

namespace Vereinshafen\Core\Menu;

/** An entry of the menu. $icon is the name of a core icon, or a Twig path such as "@Example/icons/note.svg"; $right is an attribute for is_granted. */
final readonly class MenuItem
{
    public const string CLUB = 'club';
    public const string SYSTEM = 'system';

    public function __construct(
        public string $labelKey,
        public string $domain,
        public string $route,
        public string $icon,
        public string $section = self::CLUB,
        public int $order = 100,
        public ?string $right = null,
    ) {
    }
}
