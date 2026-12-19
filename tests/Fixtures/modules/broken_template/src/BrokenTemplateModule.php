<?php

namespace Vereinshafen\Fixture\BrokenTemplate;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class BrokenTemplateModule extends FixtureModule
{
    public function id(): string
    {
        return 'broken_template';
    }

    public function bundle(): string
    {
        return BrokenTemplateBundle::class;
    }
}
