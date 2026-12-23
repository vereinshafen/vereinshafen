<?php

namespace Vereinshafen\Core\Security;

/** Response headers every page carries; used by the response subscriber and by PlainResponse. */
final class SecurityHeaders
{
    /**
     * @return array<string, string>
     */
    public static function forPage(bool $secure): array
    {
        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ];
        if ($secure) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    /**
     * Headers of the pages answered before the kernel (no scripts).
     *
     * @return array<string, string>
     */
    public static function forPlainPage(bool $secure): array
    {
        $headers = self::forPage($secure);
        $headers['Content-Security-Policy'] = "frame-ancestors 'self'; script-src 'none'";

        return $headers;
    }
}
