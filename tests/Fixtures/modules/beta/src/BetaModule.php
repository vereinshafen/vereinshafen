<?php

namespace Vereinshafen\Fixture\Beta;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class BetaModule extends FixtureModule
{
    public function id(): string
    {
        return 'beta';
    }

    public function bundle(): string
    {
        return BetaBundle::class;
    }

    public function requires(): array
    {
        return ['alpha'];
    }
}
