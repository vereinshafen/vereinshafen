<?php

namespace Vereinshafen\User;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** The one rule for a new password: at least MIN_LENGTH characters, whatever they are. */
final class NewPassword
{
    public const int MIN_LENGTH = 10;

    /** @return list<Constraint> */
    public static function constraints(): array
    {
        return [new NotBlank(), new Length(min: self::MIN_LENGTH)];
    }
}
