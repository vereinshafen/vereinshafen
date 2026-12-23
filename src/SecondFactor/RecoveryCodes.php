<?php

namespace Vereinshafen\Core\SecondFactor;

/** Recovery codes: ten per set, 16 characters of [a-z2-9] shown as four groups of four. */
final class RecoveryCodes
{
    public const int COUNT = 10;

    private const string ALPHABET = 'abcdefghijklmnopqrstuvwxyz23456789';

    /** @return list<string> */
    public static function generate(): array
    {
        $codes = [];
        for ($i = 0; $i < self::COUNT; ++$i) {
            $characters = '';
            for ($j = 0; $j < 16; ++$j) {
                $characters .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $codes[] = implode('-', str_split($characters, 4));
        }

        return $codes;
    }

    /** sha256 hex of the code in lower case without spaces and dashes. */
    public static function hash(string $code): string
    {
        return hash('sha256', strtolower(str_replace([' ', '-'], '', $code)));
    }
}
