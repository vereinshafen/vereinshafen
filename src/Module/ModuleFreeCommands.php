<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Console\Input\ArgvInput;

/** The commands that manage modules run on a kernel without modules, so a module that crashes cannot lock them out. */
final class ModuleFreeCommands
{
    private const array NAMES = [
        'vereinshafen:module:list',
        'vereinshafen:module:install',
        'vereinshafen:module:enable',
        'vereinshafen:module:disable',
        'vereinshafen:update',
    ];

    /** Whether the command line names one of them, also abbreviated, after global options or after `help`. */
    public static function wanted(ArgvInput $input): bool
    {
        $tokens = $input->getRawTokens();
        $name = null;
        $help = false;
        for ($i = 0; $i < count($tokens); ++$i) {
            $token = $tokens[$i];
            if ($token === '--') {
                continue;
            }
            if ($token !== '' && $token[0] === '-') {
                if ($token === '--env' || $token === '-e') {
                    ++$i;
                }
                continue;
            }
            if ($name === null && $token === 'help') {
                $help = true;
                $name = '';
                continue;
            }
            $name = $token;
            break;
        }
        if ($name === null || ($help && $name === '')) {
            return false;
        }

        return self::matches($name);
    }

    private static function matches(string $name): bool
    {
        $parts = explode(':', $name);
        foreach (self::NAMES as $full) {
            $segments = explode(':', $full);
            if (count($segments) !== count($parts)) {
                continue;
            }
            foreach ($parts as $index => $part) {
                if ($part === '' || !str_starts_with($segments[$index] ?? '', $part)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }
}
