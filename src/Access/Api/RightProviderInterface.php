<?php

namespace Vereinshafen\Access\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Model\Right;

/** The rights a subject or a module brings. */
#[AutoconfigureTag]
interface RightProviderInterface
{
    /** @return list<Right> */
    public function rights(): array;

    /** Heading of the group in the role form; providers with an equal heading (==) share one group. */
    public function heading(): TranslatableInterface;
}
