<?php

namespace Vereinshafen\Members\Member;

final readonly class PeriodError
{
    /**
     * @param int                   $row   key in the rows checked
     * @param 'joined_on'|'left_on' $field
     * @param string                $key   translation key, domain members
     */
    public function __construct(public int $row, public string $field, public string $key)
    {
    }
}
