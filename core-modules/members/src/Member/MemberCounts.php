<?php

namespace Vereinshafen\Members\Member;

final readonly class MemberCounts
{
    /** Only members who have not left; missingRequired: members, not values. */
    public function __construct(public int $total, public int $withoutEmail, public int $missingRequired)
    {
    }
}
