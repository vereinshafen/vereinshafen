<?php

namespace Vereinshafen\Fixture\Alpha;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Tests\Support\FixtureModule;

final class AlphaModule extends FixtureModule
{
    public const string USE = 'alpha.use';

    public function id(): string
    {
        return 'alpha';
    }

    public function bundle(): string
    {
        return AlphaBundle::class;
    }

    public function rights(): array
    {
        return [new Right(self::USE, 'right.use', false)];
    }
}
