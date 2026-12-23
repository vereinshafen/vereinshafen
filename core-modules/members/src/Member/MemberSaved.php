<?php

namespace Vereinshafen\Members\Member;

/** Dispatched after a member was created or changed. */
final readonly class MemberSaved
{
    /** @param list<string> $changed the identifiers of the fields that changed */
    public function __construct(public int $id, public array $changed = [])
    {
    }
}
