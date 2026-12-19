<?php

namespace Vereinshafen\Core\Access;

/** A right a module or the core offers; the key is "<owner>.<name>". */
final readonly class Right
{
    public function __construct(public string $key, public string $labelKey, public bool $areaScoped = true)
    {
    }

    /** The translation domain of the label: the owner, the part before the first dot. */
    public function domain(): string
    {
        return explode('.', $this->key, 2)[0];
    }
}
