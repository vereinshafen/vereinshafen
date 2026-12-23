<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Security\SecurityHeaders;

/** An answer written without Symfony: status, headers, HTML. */
final readonly class PlainResponse
{
    /** @param array<string, string> $headers */
    public function __construct(public int $status, public array $headers, public string $body)
    {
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
        if ('' !== $https && 'off' !== strtolower((string) $https)) {
            return true;
        }
        $url = $_SERVER['APP_URL'] ?? $_ENV['APP_URL'] ?? getenv('APP_URL');

        return \is_string($url) && str_starts_with(strtolower($url), 'https://');
    }
}
