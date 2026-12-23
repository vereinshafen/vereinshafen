<?php

namespace Vereinshafen\Fixture\Notice;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class NoticeModule extends FixtureModule
{
    public function id(): string
    {
        return 'notice';
    }

    public function bundle(): string
    {
        return NoticeBundle::class;
    }
}
