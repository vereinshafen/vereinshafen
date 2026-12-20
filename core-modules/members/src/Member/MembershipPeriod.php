<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;

/** A period of membership as other modules see it. */
final readonly class MembershipPeriod
{
    public function __construct(public DateTimeImmutable $joinedOn, public ?DateTimeImmutable $leftOn)
    {
    }
}
