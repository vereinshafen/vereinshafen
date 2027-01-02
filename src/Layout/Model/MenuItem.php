<?php

namespace Vereinshafen\Layout\Model;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class MenuItem
{
    /**
     * @param ?string $route   route of its page; null for an entry with a submenu
     * @param ?string $right   right of its page, null for every logged-in user; null for an entry with a submenu
     * @param ?string $parent  submenu this entry stands under, such as "settings"; one that does not exist means
     *                         the top level
     * @param ?string $submenu name of the submenu this entry folds out; such an entry has neither page nor right
     */
    public function __construct(
        public TranslatableInterface $label,
        public ?string $route,
        public ?string $right,
        public ?string $parent = null,
        public ?string $submenu = null
    ) {
    }
}
