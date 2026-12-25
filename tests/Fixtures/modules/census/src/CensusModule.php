<?php

namespace Vereinshafen\Fixture\Census;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Tests\Support\FixtureModule;

/** A module that brings one of each place the census of extension points measures (DOC-03). */
final class CensusModule extends FixtureModule
{
    public const string SEE = 'census.see';

    public function id(): string
    {
        return 'census';
    }

    public function bundle(): string
    {
        return CensusBundle::class;
    }

    public function rights(): array
    {
        return [new Right(self::SEE, 'right.see', false)];
    }
}
