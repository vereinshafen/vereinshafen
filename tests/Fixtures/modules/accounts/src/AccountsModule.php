<?php

namespace Vereinshafen\Fixture\Accounts;

use Vereinshafen\Core\Tests\Support\FixtureModule;

/** A module from outside that brings login accounts of its own (SEC-17). */
final class AccountsModule extends FixtureModule
{
    public function id(): string
    {
        return 'accounts';
    }

    public function bundle(): string
    {
        return AccountsBundle::class;
    }
}
