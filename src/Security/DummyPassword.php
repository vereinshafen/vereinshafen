<?php

namespace Vereinshafen\Core\Security;

/** Verifies a password against a fixed hash, so an unknown login costs the same time as a known one. */
final class DummyPassword
{
    /** Made with the algorithm and cost of the password hasher of the accounts (bcrypt, cost 13) from a random password nobody knows. */
    private const string HASH = '$2y$13$H17s1uzyXCaEjB.dZlXF3uWR3pL2b1o3gCrNmDyWfyWyaE/LXftPK';

    public static function verify(string $plainPassword): void
    {
        password_verify($plainPassword, self::HASH);
    }
}
