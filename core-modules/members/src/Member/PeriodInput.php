<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;

/** One row of the form, and what MemberInput carries. Both null: a blank row, which is ignored. */
final class PeriodInput
{
    public function __construct(public ?DateTimeImmutable $joinedOn = null, public ?DateTimeImmutable $leftOn = null)
    {
    }
}
