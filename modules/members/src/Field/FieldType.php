<?php

namespace Vereinshafen\Members\Field;

use DateTimeImmutable;

enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Boolean = 'boolean';
    case Choice = 'choice';

    /** Stored text to PHP: text, choice and number (plain decimal with a dot) string, date DateTimeImmutable, boolean bool (null is false). */
    public function decode(?string $stored): string|bool|DateTimeImmutable|null
    {
        if ($this === self::Boolean) {
            return $stored === '1';
        }
        if ($stored === null) {
            return null;
        }

        return $this === self::Date ? (DateTimeImmutable::createFromFormat('!Y-m-d', $stored) ?: null) : $stored;
    }

    /** The reverse; '' and null and false become null, which means: no row. */
    public function encode(string|bool|DateTimeImmutable|null $value): ?string
    {
        return match (true) {
            $value === null, $value === '', $value === false => null,
            $value === true => '1',
            $value instanceof DateTimeImmutable => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
