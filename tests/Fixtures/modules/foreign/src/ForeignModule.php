<?php

namespace Vereinshafen\Fixture\Foreign;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class ForeignModule extends FixtureModule
{
    public function id(): string
    {
        return 'foreign';
    }

    public function bundle(): string
    {
        return ForeignBundle::class;
    }
}
