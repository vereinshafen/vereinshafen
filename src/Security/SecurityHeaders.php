<?php

namespace Vereinshafen\Core\Security;

/** Response headers every page carries; used by the response subscriber and by PlainResponse. */
final class SecurityHeaders
{
    /**
     * @param array<string, list<string>> $sources key of extra.vereinshafen.sources => origins
     *
     * @return array<string, string>
     */
    public static function forPage(bool $secure, string $nonce, array $sources = []): array
    {
        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'nonce-" . $nonce . "'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"],
            'connect-src' => ["'self'"],
            'frame-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ];
        $directiveOf = ['script' => 'script-src', 'style' => 'style-src', 'image' => 'img-src', 'font' => 'font-src', 'connect' => 'connect-src', 'frame' => 'frame-src'];
        foreach ($sources as $key => $origins) {
            $name = $directiveOf[$key] ?? null;
            if ($name === null) {
                continue;
            }
            foreach ($origins as $origin) {
                if (!in_array($origin, $directives[$name], true)) {
                    $directives[$name][] = $origin;
                }
            }
        }
        $policy = implode('; ', array_map(static fn(string $name, array $values): string => $name . ' ' . implode(' ', $values), array_keys($directives), $directives));

        return self::headers($secure, $policy);
    }

    /** @return array<string, string> */
    private static function headers(bool $secure, string $policy): array
    {
        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => $policy,
        ];
        if ($secure) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    /**
     * Headers of the pages answered before the kernel (no scripts, but the one the nonce names).
     *
     * @return array<string, string>
     */
    public static function forPlainPage(bool $secure, ?string $nonce = null): array
    {
        return self::headers($secure, "frame-ancestors 'self'; script-src " . ($nonce === null ? "'none'" : "'nonce-" . $nonce . "'"));
    }
}
