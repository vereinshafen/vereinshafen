<?php

namespace Vereinshafen\Core\Tests\Support;

use Vereinshafen\Core\Module\ModuleInterface;

/** What the manifests of the test modules have in common. */
abstract class FixtureModule implements ModuleInterface
{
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
        return [];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
