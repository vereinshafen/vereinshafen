<?php

namespace Vereinshafen\Core\Module;

/** What a job of a module run stored: the output (a manifest as JSON for "describe") or the error. */
final readonly class ModuleRunResult
{
    public function __construct(public bool $ok, public string $output, public ?string $error)
    {
    }
}
