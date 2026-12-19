<?php

namespace Vereinshafen\Core\Module;

/** The rules for the id of a module: it is the prefix of its tables, its URL segment and its asset folder. */
final class ModuleId
{
    /** The core and the first URL segments and asset folders of the core. */
    private const array RESERVED = [
        'core', 'system', 'login', 'logout', 'setup', 'assets', 'styles', 'controllers', 'vendor', 'tabler',
        'bundles', 'build', 'public', 'api', 'profiler', 'wdt',
    ];

    /**
     * @param list<string> $taken ids already registered
     *
     * @return string|null why the id cannot be used
     */
    public static function refusal(string $id, array $taken): ?string
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $id) !== 1 || str_contains($id, '__') || str_ends_with($id, '_')) {
            return sprintf('The id "%s" is invalid: it needs lower-case letters, digits and single underscores, begins with a letter and does not end with an underscore.', $id);
        }
        if (in_array($id, self::RESERVED, true)) {
            return sprintf('The id "%s" is reserved for the core.', $id);
        }
        if (in_array($id, $taken, true)) {
            return sprintf('The id "%s" is already used by another module.', $id);
        }

        return null;
    }
}
