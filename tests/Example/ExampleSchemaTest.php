<?php

namespace Vereinshafen\Core\Tests\Example;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\SchemaContractTestCase;

final class ExampleSchemaTest extends SchemaContractTestCase
{
    #[Test]
    public function MOD_09_MigrationsMatchEntities(): void
    {
        self::assertMigrationsMatchEntities('example');
    }
}
