<?php

namespace Vereinshafen\Finance\Import;

use DateTimeImmutable;

/** Builds the external ids of the entries of one file (ARCHITECTURE "File import"). */
final class ExternalId
{
    /** @var array<string, int> */
    private array $seen = [];

    public function next(DateTimeImmutable $bookedOn, ?string $reference, int $cents, string $account, string $name, string $purpose): string
    {
        $reference = trim((string) $reference);
        $date = $bookedOn->format('Y-m-d');
        if ($reference !== '' && !in_array(strtoupper($reference), ['NONREF', 'NOTPROVIDED'], true)) {
            $id = 'ref:' . $reference;
        } else {
            $id = 'h:' . substr(hash('sha256', implode('|', [$date, (string) $cents, self::normalise($account), self::normalise($name), self::normalise($purpose)])), 0, 32);
        }

        $count = $this->seen[$date . '|' . $id] = ($this->seen[$date . '|' . $id] ?? 0) + 1;

        return $count > 1 ? $id . '#' . $count : $id;
    }

    private static function normalise(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtoupper($text)));
    }
}
