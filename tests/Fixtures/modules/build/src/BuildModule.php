<?php

namespace Vereinshafen\Fixture\Build;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Tests\Support\FixtureModule;

/** A module whose pages begin with /build/, as the folder of the built assets did (SEC-11). */
final class BuildModule extends FixtureModule
{
    public const string USE = 'build.use';

    public function id(): string
    {
        return 'build';
    }

    public function bundle(): string
    {
        return BuildBundle::class;
    }

    public function rights(): array
    {
        return [new Right(self::USE, 'right.use', false)];
    }
}
