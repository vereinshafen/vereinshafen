<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Security\SecurityHeaders;

/** An answer written without Symfony: status, headers, HTML. */
final readonly class PlainResponse
{
    /** @var array<string, string> */
    public array $headers;

    /**
     * @param array<string, string> $headers
     * @param string|null           $nonce   the script the page may run; without it no script runs
     */
    public function __construct(public int $status, array $headers, public string $body, ?string $nonce = null)
    {
        $this->headers = $nonce === null ? $headers : $headers + SecurityHeaders::forPlainPage(self::isSecure(), $nonce);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers + SecurityHeaders::forPlainPage(self::isSecure()) as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }

    private static function isSecure(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        if ($https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }
        $url = $_SERVER['APP_URL'] ?? $_ENV['APP_URL'] ?? getenv('APP_URL');

        return is_string($url) && str_starts_with(strtolower($url), 'https://');
    }
}
