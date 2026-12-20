<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\SchemaContractTestCase;

final class FinanceSchemaTest extends SchemaContractTestCase
{
    #[Test]
    public function MOD_09_MigrationsMatchEntities(): void
    {
        self::assertMigrationsMatchEntities('finance');
    }
}
