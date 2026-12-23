<?php

namespace Vereinshafen\Core\Module;

use Composer\Semver\Semver;
use Symfony\Component\Finder\Finder;
use UnexpectedValueException;
use Vereinshafen\Core\Version;

final readonly class InstalledModule
{
    private const array SOURCE_KINDS = ['script', 'style', 'image', 'font', 'connect', 'frame'];

    /**
     * @param string                      $path         real path of the folder
     * @param string                      $manifest     class name from extra.vereinshafen.module
     * @param string                      $version      from composer.json, '' without one
     * @param array<string, list<string>> $autoload     autoload.psr-4: prefix => absolute folders
     * @param mixed                       $requiresCore extra.vereinshafen.requires-core as it stands in composer.json, null without one
     * @param mixed                       $sources      extra.vereinshafen.sources as it stands in composer.json, null without one
     * @param string                      $folder       name of the folder in the modules directory (a link keeps its own name), valid UTF-8; '' for a delivered module
     */
    public function __construct(
        public string $package,
        public string $path,
        public string $manifest,
        public string $version,
        public array $autoload,
        public bool $delivered = false,
        public string $folder = '',
        public mixed $requiresCore = null,
        public mixed $sources = null,
    ) {
    }

    /** @throws ModuleFolderException with the reason */
    public static function fromFolder(string $folder, bool $delivered = false): self
    {
        $path = realpath($folder);
        $json = $path === false ? false : @file_get_contents($path . '/composer.json');
        if ($path === false || $json === false) {
            throw new ModuleFolderException('There is no composer.json.');
        }
        $composer = json_decode($json, true);
        if (!is_array($composer)) {
            throw new ModuleFolderException('The composer.json is not valid JSON.');
        }
        $package = $composer['name'] ?? null;
        if (!is_string($package) || $package === '') {
            throw new ModuleFolderException('The composer.json has no package name.');
        }
        if (($composer['type'] ?? null) !== 'vereinshafen-module') {
            throw new ModuleFolderException(sprintf('The composer.json of "%s" does not have the type vereinshafen-module.', $package));
        }
        $extra = $composer['extra'] ?? null;
        $vereinshafen = is_array($extra) ? ($extra['vereinshafen'] ?? null) : null;
        $manifest = is_array($vereinshafen) ? ($vereinshafen['module'] ?? null) : null;
        if (!is_string($manifest) || $manifest === '') {
            throw new ModuleFolderException(sprintf('The package "%s" names no manifest class in extra.vereinshafen.module.', $package));
        }

        $autoload = [];
        $psr4 = is_array($composer['autoload'] ?? null) ? ($composer['autoload']['psr-4'] ?? null) : null;
        foreach (is_array($psr4) ? $psr4 : [] as $prefix => $folders) {
            foreach (is_array($folders) ? $folders : [$folders] as $entry) {
                if (is_string($entry)) {
                    $autoload[(string) $prefix][] = rtrim($path . '/' . trim($entry, '/'), '/');
                }
            }
        }

        return new self($package, $path, $manifest, is_string($composer['version'] ?? null) ? $composer['version'] : '', $autoload, $delivered, $delivered ? '' : mb_scrub(basename($folder), 'UTF-8'), $vereinshafen['requires-core'] ?? null, $vereinshafen['sources'] ?? null);
    }

    /** Why the module does not fit this version of the application; null when it fits. A delivered module always fits. */
    public function misfit(string $version = Version::CURRENT): ?string
    {
        if ($this->delivered) {
            return null;
        }

        return $this->versionMisfit($version) ?? $this->sourcesProblem();
    }

    private function versionMisfit(string $version): ?string
    {
        $constraint = $this->requiresCore;
        if ($constraint === null) {
            return 'The module does not state which versions of Vereinshafen it fits (extra.vereinshafen.requires-core in its composer.json).';
        }
        $invalid = sprintf('The versions of Vereinshafen the module states (%s) are not a version constraint.', json_encode($constraint, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (!is_string($constraint) || trim($constraint) === '') {
            return $invalid;
        }
        try {
            return Semver::satisfies($version, $constraint) ? null : sprintf('The module fits Vereinshafen %s, this is %s.', $constraint, $version);
        } catch (UnexpectedValueException) {
            return $invalid;
        }
    }

    /** Why extra.vereinshafen.sources cannot be used; null when it is absent or usable. */
    public function sourcesProblem(): ?string
    {
        $entry = $this->sources;
        if ($entry === null) {
            return null;
        }
        $shown = static fn(mixed $value): string => (string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
            return sprintf('The entry extra.vereinshafen.sources (%s) is not an object of kinds and their servers.', $shown($entry));
        }
        foreach ($entry as $key => $origins) {
            if (!in_array($key, self::SOURCE_KINDS, true)) {
                return sprintf('The entry extra.vereinshafen.sources names the unknown key "%s" (allowed: %s).', $key, implode(', ', self::SOURCE_KINDS));
            }
            if (!is_array($origins) || !array_is_list($origins)) {
                return sprintf('The entry extra.vereinshafen.sources has for "%s" %s, which is not a list of servers.', $key, $shown($origins));
            }
            foreach ($origins as $origin) {
                if (!is_string($origin) || preg_match('~^https://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?$~', $origin) !== 1) {
                    return sprintf('The entry extra.vereinshafen.sources has for "%s" the server %s, which is not of the form https://host or https://host:port.', $key, $shown($origin));
                }
            }
        }

        return null;
    }

    /** @return array<string, list<string>> the usable entry, [] when absent or unusable */
    public function sources(): array
    {
        if ($this->sources === null || $this->sourcesProblem() !== null || !is_array($this->sources)) {
            return [];
        }
        /** @var array<string, list<string>> $sources */
        $sources = $this->sources;

        return $sources;
    }

    /** <version>@<xxh128 over the sorted relative paths and contents>; only when a folder is taken in or switched on. */
    public function reference(): string
    {
        $hash = hash_init('xxh128');
        foreach ((new Finder())->files()->ignoreDotFiles(false)->in($this->path)->sortByName() as $file) {
            hash_update($hash, $file->getRelativePathname() . "\0" . $file->getContents() . "\0");
        }

        return $this->version . '@' . hash_final($hash);
    }

    /** xxh128 over path, size, mtime and ctime of every file: cheap, and changes with every write, also when an archive restores the mtime (E26). */
    public function fingerprint(): string
    {
        $hash = hash_init('xxh128');
        foreach ((new Finder())->files()->ignoreDotFiles(false)->in($this->path)->sortByName() as $file) {
            hash_update($hash, sprintf("%s\0%d\0%d\0%d\0", $file->getRelativePathname(), $file->getSize(), $file->getMTime(), $file->getCTime()));
        }

        return hash_final($hash);
    }
}
