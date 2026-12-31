<?php

namespace Vereinshafen\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The one place that reads and writes modules/enabled.json, a JSON array of ids.
 */
final readonly class EnabledModulesFile
{
    public function __construct(
        #[Autowire('%vereinshafen.modules_directory%')]
        private string $modulesDirectory
    ) {
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $json = @file_get_contents($this->file());

        return $json === false ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function enable(string $id): void
    {
        $ids = $this->ids();
        if (!in_array($id, $ids, true)) {
            $ids[] = $id;
            $this->write($ids);
        }
    }

    /**
     * @return bool false: the id was not enabled
     */
    public function disable(string $id): bool
    {
        $ids = $this->ids();
        if (!in_array($id, $ids, true)) {
            return false;
        }
        $this->write(array_values(array_diff($ids, [$id])));

        return true;
    }

    /**
     * @param list<string> $ids
     */
    private function write(array $ids): void
    {
        new Filesystem()->dumpFile($this->file(), json_encode($ids, JSON_THROW_ON_ERROR));
    }

    private function file(): string
    {
        return $this->modulesDirectory . '/enabled.json';
    }
}
