<?php

namespace Vereinshafen\Core\Access;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('vereinshafen.right_provider')]
interface RightProviderInterface
{
    /** @return iterable<Right> */
    public function rights(): iterable;
}
