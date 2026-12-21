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
}
