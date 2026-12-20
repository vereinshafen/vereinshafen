<?php

namespace Vereinshafen\Finance\Import;

final readonly class UnreadableEntry
{
    /**
     * @param int                  $position   entry number (camt, from 1 over the file) or line number (CSV); 0 for the whole file
     * @param string               $reason     translation key
     * @param array<string, mixed> $parameters
     * @param string               $file       set by the reader to the file (or ZIP entry) name
     */
    public function __construct(
        public int $position,
        public string $reason,
        public array $parameters = [],
        public string $domain = 'finance',
        public string $file = '',
    ) {
    }

    public function inFile(string $file): self
    {
        return new self($this->position, $this->reason, $this->parameters, $this->domain, $file);
    }
}
