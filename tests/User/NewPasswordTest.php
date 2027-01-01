<?php

namespace Vereinshafen\Tests\User;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Vereinshafen\User\Validator\NewPasswordConstraint;

final class NewPasswordTest extends TestCase
{
    public function testSEC_11_AtLeastTenCharacters(): void
    {
        $validator = Validation::createValidator();

        self::assertCount(1, $validator->validate('abcdefghi', new NewPasswordConstraint()));
        self::assertCount(0, $validator->validate('aaaaaaaaaa', new NewPasswordConstraint()));
        self::assertCount(0, $validator->validate('ääääääääää', new NewPasswordConstraint()));
    }
}
