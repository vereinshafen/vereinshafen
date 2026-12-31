<?php

namespace Vereinshafen\Module;

use RuntimeException;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * An uploaded archive that is no usable module; the reason is shown to the administrator.
 */
final class RefusedArchive extends RuntimeException
{
    public function __construct(public readonly TranslatableMessage $reason)
    {
        parent::__construct($reason->getMessage());
    }
}
