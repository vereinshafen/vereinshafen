<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Environment\Setting;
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
        // @phpstan-ignore vereinshafen.environmentRead (HTTPS is a request variable of the web server, no setting)
        $https = $_SERVER['HTTPS'] ?? '';
        if ($https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }

        return str_starts_with(strtolower(Setting::AppUrl->in($_SERVER + $_ENV + getenv())), 'https://');
    }
}
