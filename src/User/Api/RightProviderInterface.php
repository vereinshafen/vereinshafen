<?php

namespace Vereinshafen\User\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Vereinshafen\User\Model\Right;

/** The rights a subject or a module brings. */
#[AutoconfigureTag]
interface RightProviderInterface
{
    /** @return list<Right> */
    public function rights(): array;
}
