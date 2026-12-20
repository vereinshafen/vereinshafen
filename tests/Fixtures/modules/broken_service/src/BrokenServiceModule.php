<?php

namespace Vereinshafen\Fixture\BrokenService;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class BrokenServiceModule extends FixtureModule
{
    public function id(): string
    {
        return 'broken_service';
    }

    public function bundle(): string
    {
        return BrokenServiceBundle::class;
    }
}
