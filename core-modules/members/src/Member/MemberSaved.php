<?php

namespace Vereinshafen\Members\Member;

/** Dispatched after a member was created or changed. */
final readonly class MemberSaved
{
    public function __construct(public int $id)
    {
    }
}
