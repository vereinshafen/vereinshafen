<?php

namespace Vereinshafen\Finance\Year;

use DomainException;

final class YearRefusedException extends DomainException
{
    public function __construct(public readonly YearRefusal $reason)
    {
        parent::__construct('Year refused: ' . $reason->value);
    }

    /** In the translation domain finance. */
    public function translationKey(): string
    {
        return 'year.refused.' . $this->reason->value;
    }
}
