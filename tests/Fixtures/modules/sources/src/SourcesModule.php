<?php

namespace Vereinshafen\Fixture\Sources;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class SourcesModule extends FixtureModule
{
    public function id(): string
    {
        return 'sources';
    }

    public function bundle(): string
    {
        return SourcesBundle::class;
    }
}
