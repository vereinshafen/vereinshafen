<?php

namespace Vereinshafen\Core\Environment;

/** set_time_limit where the host allows it: shared hosting often disables the function. */
final class TimeLimit
{
    public static function set(int $seconds): void
    {
        if (function_exists('set_time_limit')) {
            set_time_limit($seconds);
        }
    }

    /** ignore_user_abort where the host allows it. */
    public static function ignoreAbort(): void
    {
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
    }
}
