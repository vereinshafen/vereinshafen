<?php

namespace Vereinshafen\Core\Tests\Support;

/** Sets a variable for this process and the processes it starts (Symfony Process passes on $_SERVER and $_ENV). */
final class TestEnvironment
{
    public static function set(string $name, string $value): void
    {
        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }

    public static function unset(string $name): void
    {
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
    }

    /**
     * A variable listed in SYMFONY_DOTENV_VARS counts as read from .env, and bootEnv of a child process would read
     * it again. Without the entry the value stays a real environment variable.
     */
    public static function keepOutOfDotenv(string ...$names): void
    {
        $vars = $_SERVER['SYMFONY_DOTENV_VARS'] ?? null;
        if (is_string($vars)) {
            self::set('SYMFONY_DOTENV_VARS', implode(',', array_diff(explode(',', $vars), $names)));
        }
    }
}
