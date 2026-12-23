<?php

namespace Vereinshafen\Core\SecondFactor;

use RuntimeException;

/** The last second factor cannot be removed while a role the account holds requires one. */
final class FactorRequiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A role of the account requires a second factor.');
    }
}
