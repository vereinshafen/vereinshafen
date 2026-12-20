<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\SchemaContractTestCase;

final class MembersSchemaTest extends SchemaContractTestCase
{
    #[Test]
    public function MOD_09_MigrationsMatchEntities(): void
    {
        self::assertMigrationsMatchEntities('members');
    }
}
