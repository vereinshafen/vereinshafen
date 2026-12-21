<?php

namespace Vereinshafen\Members\Member;

use DomainException;

final class MemberEmailTakenException extends DomainException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct('Another member has this e-mail address.');
    }
}
