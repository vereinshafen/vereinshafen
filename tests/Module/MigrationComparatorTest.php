<?php

namespace Vereinshafen\Tests\Module;

use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Module\MigrationComparator;

final class MigrationComparatorTest extends TestCase
{
    /**
     * Two migrations and the sign of their comparison: -1 when the first runs first, 1 when it runs later.
     *
     * @return array<string, array{string, string, int}>
     */
    public static function migrations(): array
    {
        $coreArea = 'Vereinshafen\\Migrations\\Version20270102100050_CreateArea';
        $moduleLater = 'Vereinshafen\\Fixture\\Migrations\\Version20270102120000_CreateFixtureNote';

        return [
            'later module after the core although its namespace sorts first' => [$moduleLater, $coreArea, 1],
            'earlier core before the later module' => [$coreArea, $moduleLater, -1],
            'equal timestamps by the full class name' => [
                'Vereinshafen\\Migrations\\Version20270102100000_CreateRole',
                'Vereinshafen\\Places\\Migrations\\Version20270102100000_AddIndex',
                -1
            ],
            'equal timestamps by the full class name, reversed' => [
                'Vereinshafen\\Places\\Migrations\\Version20270102100000_AddIndex',
                'Vereinshafen\\Migrations\\Version20270102100000_CreateRole',
                1
            ],
            'the same migration' => [$coreArea, $coreArea, 0]
        ];
    }

    #[DataProvider('migrations')]
    public function testMOD_34_ByTimestampThenFullName(string $first, string $second, int $sign): void
    {
        $result = new MigrationComparator()->compare(new Version($first), new Version($second));

        self::assertSame($sign, $result <=> 0);
    }
}
