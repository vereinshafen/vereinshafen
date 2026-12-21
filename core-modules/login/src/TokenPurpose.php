<?php

namespace Vereinshafen\Login;

/** What a login token is for; each purpose has its own lifetime. */
enum TokenPurpose: string
{
    case Invitation = 'invitation';
    case Reset = 'reset';

    public function lifetime(): string
    {
        return match ($this) {
            self::Invitation => '+7 days',
            self::Reset => '+1 hour',
        };
    }
}
