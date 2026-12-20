<?php

namespace Vereinshafen\Fixture\ImportFormat;

use Vereinshafen\Core\Tests\Support\FixtureModule;

final class ImportFormatModule extends FixtureModule
{
    public function id(): string
    {
        return 'import_format';
    }

    public function bundle(): string
    {
        return ImportFormatBundle::class;
    }

    public function requires(): array
    {
        return ['finance'];
    }
}
