<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\SchemaContractTestCase;

final class MassMailSchemaTest extends SchemaContractTestCase
{
    #[Test]
    public function MOD_09_MigrationsMatchEntities(): void
    {
        self::assertMigrationsMatchEntities('mass_mail');
    }
}
