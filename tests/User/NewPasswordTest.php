<?php

namespace Vereinshafen\Tests\User;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Vereinshafen\User\NewPassword;

final class NewPasswordTest extends TestCase
{
    public function testSEC_11_AtLeastTenCharacters(): void
    {
        $validator = Validation::createValidator();

        self::assertCount(1, $validator->validate('abcdefghi', new NewPassword()));
        self::assertCount(0, $validator->validate('aaaaaaaaaa', new NewPassword()));
        self::assertCount(0, $validator->validate('ääääääääää', new NewPassword()));
    }
}
