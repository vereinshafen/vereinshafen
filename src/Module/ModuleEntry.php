<?php

namespace Vereinshafen\Core\Module;

/** A registered module in modules.json. */
final readonly class ModuleEntry
{
    /**
     * What the list and the dependency rules need is kept here, from the description the child process gave
     * (see described()), so the manifest class is only loaded for a module that runs.
     *
     * @param bool         $missing     registered, but its folder is not there
     * @param list<string> $requires    ids of modules that must run
     * @param list<string> $optional    ids of modules it uses when they run
     * @param string       $name        translation key of the name; empty: the id is shown
     * @param string       $description translation key of the description
     * @param string       $folder      the folder it was taken in from, '' when not recorded
     * @param string       $notified    the version a failure mail of a take-over went out for, '' when none
     */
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
        public array $requires = [],
        public array $optional = [],
        public string $name = '',
        public string $description = '',
        public string $folder = '',
        public string $notified = '',
    ) {
    }

    /** Whether the package found is the one this entry was taken in from. */
    public function livesIn(?InstalledModule $package): bool
    {
        return $package !== null && ($package->delivered || $this->folder === '' || $this->folder === $package->folder);
    }

    public function inFolder(string $folder): self
    {
        return $this->copy(folder: $folder);
    }

    public function withReference(string $reference): self
    {
        return $this->copy(reference: $reference);
    }

    /** Clears faulty. */
    public function switched(bool $enabled): self
    {
        return $this->copy(enabled: $enabled, faulty: null);
    }

    public function asFaulty(string $message): self
    {
        return $this->copy(enabled: false, faulty: $message);
    }

    /** A failed take-over: stays switched on, does not run, is tried again after its folder changed. */
    public function asHeldFaulty(string $message): self
    {
        return $this->copy(enabled: $this->enabled, faulty: $message);
    }

    public function notifiedFor(string $version): self
    {
        return $this->copy(notified: $version);
    }

    public function asMissing(bool $missing): self
    {
        return $this->copy(missing: $missing);
    }

    /** Takes over what the manifest says now; the switch, the fault and the reference stay. */
    public function described(ModuleDescription $description): self
    {
        return $this->copy(
            bundle: $description->bundle,
            installedVersion: $description->version,
            requires: $description->requires,
            optional: $description->optional,
            name: $description->name,
            description: $description->description,
        );
    }

    /**
     * @param list<string>|null $requires
     * @param list<string>|null $optional
     */
    private function copy(
        ?bool $enabled = null,
        ?string $faulty = null,
        ?bool $missing = null,
        ?string $bundle = null,
        ?string $installedVersion = null,
        ?array $requires = null,
        ?array $optional = null,
        ?string $name = null,
        ?string $description = null,
        ?string $folder = null,
        ?string $reference = null,
        ?string $notified = null,
    ): self {
        return new self(
            $this->id,
            $this->package,
            $this->manifest,
            $bundle ?? $this->bundle,
            $installedVersion ?? $this->installedVersion,
            $reference ?? $this->reference,
            $enabled ?? $this->enabled,
            // Only switched() and asFaulty() pass a fault; the others keep it.
            $enabled === null ? $this->faulty : $faulty,
            $missing ?? $this->missing,
            $requires ?? $this->requires,
            $optional ?? $this->optional,
            $name ?? $this->name,
            $description ?? $this->description,
            $folder ?? $this->folder,
            $notified ?? $this->notified,
        );
    }
}
