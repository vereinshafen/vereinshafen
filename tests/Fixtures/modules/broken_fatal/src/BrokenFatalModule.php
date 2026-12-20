<?php

namespace Vereinshafen\Fixture\BrokenFatal;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class BrokenFatalModule extends FixtureModule
{
    public function id(): string
    {
        return 'broken_fatal';
    }

    public function bundle(): string
    {
        return BrokenFatalBundle::class;
    }
}
