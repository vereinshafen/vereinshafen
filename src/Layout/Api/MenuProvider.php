<?php

namespace Vereinshafen\Layout\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Entries a subject of the core or a module adds to the menu on the left. */
#[AutoconfigureTag]
interface MenuProvider
{
    /** @return list<MenuItem> */
    public function menuItems(): array;
}
