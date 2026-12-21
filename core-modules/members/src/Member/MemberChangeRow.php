<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;

final readonly class MemberChangeRow
{
    /** @param list<string> $fields German labels */
    public function __construct(public DateTimeImmutable $at, public string $author, public array $fields)
    {
    }
}
