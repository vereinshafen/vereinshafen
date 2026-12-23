<?php

namespace Vereinshafen\MassMail;

use Vereinshafen\Members\Member\MemberView;

final class Placeholders
{
    public const array NAMES = ['name', 'first_name', 'nickname'];

    private const string PATTERN = '/\{\{([^{}]*)\}\}/';

    /** @return list<string> what stands between {{ and }} and is not a placeholder (also {{Name}}) */
    public static function unknownIn(string $text): array
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $text, $matches);

        return array_values(array_unique(array_filter(
            $matches[1],
            static fn(string $name): bool => !in_array($name, self::NAMES, true)
        )));
    }

    /** @return array<string, string> */
    public static function values(MemberView $member): array
    {
        return [
            'name' => $member->firstName . ' ' . $member->lastName,
            'first_name' => $member->firstName,
            'nickname' => $member->nickname ?? $member->firstName,
        ];
    }

    /** One pass: a {{...}} inside a value stays as it is. */
    public static function render(string $text, MemberView $member): string
    {
        $values = self::values($member);

        return (string) preg_replace_callback(
            self::PATTERN,
            static fn(array $match): string => $values[$match[1]] ?? $match[0],
            $text
        );
    }
}
