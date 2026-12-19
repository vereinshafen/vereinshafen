<?php

namespace Vereinshafen\Core\Module;

/** The extension points of the module interface that exist; the developer handbook has a heading for each. */
final class ExtensionPoints
{
    /**
     * @return array<string, string> extension point => heading in docs/dev/
     */
    public static function all(): array
    {
        return [
            'route-option-public' => 'Public routes',
            'rights' => 'Rights and access checks',
            'lists' => 'Lists',
        ];
    }
}
