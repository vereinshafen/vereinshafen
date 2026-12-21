<?php

namespace Vereinshafen\Core\Install;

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
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
