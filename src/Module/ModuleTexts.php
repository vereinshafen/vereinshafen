<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Name and description of a module from its German translation file; the key when that cannot be read. */
final class ModuleTexts
{
    /** @return array{string, string} name and description */
    public function of(string $id, ?string $path, ?ModuleInterface $manifest): array
    {
        if ($manifest === null) {
            return [$id, ''];
        }

        $messages = [];
        if ($path !== null && is_file($file = sprintf('%s/translations/%s.de.yaml', $path, $id))) {
            try {
                $parsed = Yaml::parseFile($file);
                $messages = is_array($parsed) ? $parsed : [];
            } catch (ParseException) {
            }
        }
        $name = $messages[$manifest->name()] ?? null;
        $description = $messages[$manifest->description()] ?? null;

        return [is_string($name) ? $name : $manifest->name(), is_string($description) ? $description : $manifest->description()];
    }
}
