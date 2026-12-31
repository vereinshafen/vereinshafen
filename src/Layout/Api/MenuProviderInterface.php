<?php

namespace Vereinshafen\Layout\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Vereinshafen\Layout\Model\MenuItem;

/** Entries a subject of the core or a module adds to the menu on the left. */
#[AutoconfigureTag]
interface MenuProviderInterface
{
    /** @return list<MenuItem> */
    public function menuItems(): array;
}
