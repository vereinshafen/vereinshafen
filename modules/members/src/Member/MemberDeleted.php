<?php

namespace Vereinshafen\Members\Member;

/** Dispatched once after a member and its values are deleted; the id is the original one. */
final readonly class MemberDeleted
{
    public function __construct(public int $id)
    {
    }
}
