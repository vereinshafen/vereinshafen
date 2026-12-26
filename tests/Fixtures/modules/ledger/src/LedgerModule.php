<?php

namespace Vereinshafen\Fixture\Ledger;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class LedgerModule extends FixtureModule
{
    public function id(): string
    {
        return 'ledger';
    }

    public function bundle(): string
    {
        return LedgerBundle::class;
    }

    public function requires(): array
    {
        return ['finance'];
    }
}
