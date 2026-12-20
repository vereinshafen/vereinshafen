<?php

namespace Vereinshafen\Fixture\TestNotes;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the test module. */
final class TestnotesModule implements ModuleInterface
{
    public const string USE = 'testnotes.use';

    public function id(): string
    {
        return 'testnotes';
    }

    public function name(): string
    {
        return 'module.name';
    }

    public function description(): string
    {
        return 'module.description';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function bundle(): string
    {
        return TestnotesBundle::class;
    }

    public function requires(): array
    {
        return [];
    }

    public function optional(): array
    {
        return [];
    }

    public function rights(): array
    {
        return [new Right(self::USE, 'right.use', false)];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
