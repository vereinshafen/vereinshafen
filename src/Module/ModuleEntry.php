<?php

namespace Vereinshafen\Core\Module;

/** A registered module in modules.json. */
final readonly class ModuleEntry
{
    /** @param bool $missing registered, but the package is not installed here */
    public function __construct(
        public string $id,
        public string $package,
        public string $manifest,
        public string $bundle,
        public string $installedVersion,
        public string $reference = '',
        public bool $enabled = false,
        public ?string $faulty = null,
        public bool $missing = false,
    ) {
    }

    /** Clears faulty. */
    public function switched(bool $enabled): self
    {
        return new self($this->id, $this->package, $this->manifest, $this->bundle, $this->installedVersion, $this->reference, $enabled, null, $this->missing);
    }

    public function asFaulty(string $message): self
    {
        return new self($this->id, $this->package, $this->manifest, $this->bundle, $this->installedVersion, $this->reference, false, $message, $this->missing);
    }

    public function asMissing(bool $missing): self
    {
        return new self($this->id, $this->package, $this->manifest, $this->bundle, $this->installedVersion, $this->reference, $this->enabled, $this->faulty, $missing);
    }
}
