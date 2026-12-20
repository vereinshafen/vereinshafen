<?php

namespace Vereinshafen\Members\Member;

final readonly class MemberCounts
{
    /** Everyone on record, also those who left; active: not left; missingRequired: members, not values. */
    public function __construct(public int $total, public int $active, public int $withoutEmail, public int $missingRequired)
    {
    }
}
