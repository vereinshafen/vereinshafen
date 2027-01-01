<?php

namespace Vereinshafen\User\Validator;

use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** The one rule for a new password: at least MIN_LENGTH characters, whatever they are. */
final class NewPasswordConstraint extends Compound
{
    public const int MIN_LENGTH = 10;

    protected function getConstraints(array $options): array
    {
        return [new NotBlank(), new Length(min: self::MIN_LENGTH, minMessage: 'user.password.too_short')];
    }
}
