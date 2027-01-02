<?php

namespace Vereinshafen\Module;

use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Version;

/**
 * Migrations of the core and the modules run in the order of their timestamps, equal ones by the full class name.
 */
final class MigrationComparator implements Comparator
{
    public function compare(Version $a, Version $b): int
    {
        return [$this->timestamp($a), (string) $a] <=> [$this->timestamp($b), (string) $b];
    }

    private function timestamp(Version $version): string
    {
        preg_match('/Version(\d{14})[^\\\\]*$/', (string) $version, $matches);

        return $matches[1] ?? '';
    }
}
