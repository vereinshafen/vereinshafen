<?php

namespace Vereinshafen\Core\SecondFactor;

/**
 * The relying party of the security keys, taken from APP_URL: the id is the host without the port,
 * the origin is scheme://host[:port] (a default port is left out). Keys exist only for an https:// APP_URL.
 */
final readonly class RelyingParty
{
    private function __construct(
        private string $scheme,
        private string $host,
        private ?int $port,
    ) {
    }

    public static function fromAppUrl(string $appUrl): self
    {
        $parts = parse_url(trim($appUrl));
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $port = is_array($parts) ? ($parts['port'] ?? null) : null;
        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        return new self($scheme, $host, $port);
    }

    /** True only for an https:// APP_URL with a host. */
    public function available(): bool
    {
        return $this->scheme === 'https' && $this->host !== '';
    }

    public function id(): string
    {
        return $this->host;
    }

    public function origin(): string
    {
        return $this->scheme . '://' . $this->host . ($this->port === null ? '' : ':' . $this->port);
    }
}
