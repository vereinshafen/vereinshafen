<?php

namespace Vereinshafen\Members\Member;

use DomainException;

final class MemberNotFoundException extends DomainException
{
    public function __construct(public readonly int $id)
    {
        parent::__construct(sprintf('There is no member %d.', $id));
    }
}
