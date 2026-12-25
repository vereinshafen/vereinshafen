<?php

namespace Vereinshafen\Fixture\Acting;

use Vereinshafen\Core\Tests\Support\FixtureModule;

/**
 * A module that books in each way a module can start work (command, scheduled
 * task, queued message, public page) and records who acts (SEC-20, SEC-21);
 * tests/Support/ActingProbe.php reads what it recorded.
 */
final class ActingModule extends FixtureModule
{
    public function id(): string
    {
        return 'acting';
    }

    public function bundle(): string
    {
        return ActingBundle::class;
    }

    public function requires(): array
    {
        return ['members', 'finance'];
    }
}
