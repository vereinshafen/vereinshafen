<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Module\ModuleSet;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class ModuleSetTest extends ModuleTestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function requiredModule(): iterable
    {
        yield 'on' => ['on', ['alpha', 'beta']];
        yield 'off' => ['off', []];
        yield 'faulty' => ['faulty', []];
        yield 'missing' => ['missing', []];
        yield 'not registered' => ['not registered', []];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('requiredModule')]
    public function MOD_03_ExtensionRunsOnlyWithItsModules(string $alpha, array $expected): void
    {
        // The extension stands first, so the order is not that of the file.
        $state = (new ModuleState())->with(self::entry('beta'));
        $entry = self::entry('alpha');
        $state = match ($alpha) {
            'on' => $state->with($entry),
            'off' => $state->with($entry->switched(false)),
            'faulty' => $state->with($entry->asFaulty('Kaputt')),
            'missing' => $state->with($entry->asMissing(true)),
            default => $state,
        };

        self::assertSame($expected, array_keys(ModuleSet::of($state)->loaded()));
    }
}
