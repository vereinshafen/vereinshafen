<?php

namespace Vereinshafen\Core\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('vereinshafen.menu')]
interface MenuContributorInterface
{
    /** @return iterable<MenuItem> */
    public function items(): iterable;
}
