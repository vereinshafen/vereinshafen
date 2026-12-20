<?php

namespace Vereinshafen\Core\Tests\Support;

/**
 * Reads the text of a PDF as Dompdf writes it: content streams compressed with
 * FlateDecode, text in UTF-16BE inside "( ) Tj" and "[ ] TJ" with PDF escapes.
 */
final class PdfText
{
    /** @return string the text of all pages, one line per text operator, in the order of the file */
    public static function of(string $pdf): string
    {
        preg_match_all('/<<(.*?)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams, PREG_SET_ORDER);
        $lines = [];
        foreach ($streams as [, $dictionary, $data]) {
            if (str_contains($dictionary, '/FlateDecode')) {
                $data = @gzuncompress($data);
                if ($data === false) {
                    continue;
                }
            }
            preg_match_all('/\[((?:[^\]\\\\]|\\\\.)*)\]\s*TJ|\(((?:[^)\\\\]|\\\\.)*)\)\s*Tj/s', $data, $operators, PREG_SET_ORDER);
            foreach ($operators as $operator) {
                if (($operator[2] ?? '') !== '' || ($operator[1] ?? '') === '') {
                    $lines[] = self::decode($operator[2] ?? '');
                    continue;
                }
                preg_match_all('/\(((?:[^)\\\\]|\\\\.)*)\)/s', $operator[1], $parts);
                $lines[] = implode('', array_map(self::decode(...), $parts[1]));
            }
        }

        return implode("\n", $lines);
    }

    private static function decode(string $literal): string
    {
        $bytes = (string) preg_replace_callback(
            '/\\\\([0-7]{1,3}|\r\n|[\r\n]|.)/s',
            static fn(array $escape): string => match (true) {
                ctype_digit($escape[1]) => chr(octdec($escape[1]) & 0xFF),
                in_array($escape[1], ["\r\n", "\r", "\n"], true) => '',
                default => ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"][$escape[1]] ?? $escape[1],
            },
            $literal
        );

        // Text of the embedded fonts is UTF-16BE; plain text of a core font has no zero byte.
        if (strlen($bytes) % 2 === 0 && str_contains($bytes, "\0")) {
            $text = mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
            if (mb_check_encoding($text, 'UTF-8') && !str_contains($text, "\u{FFFD}")) {
                return $text;
            }
        }

        return $bytes;
    }
}
