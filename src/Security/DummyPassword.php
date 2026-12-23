<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

/** Verifies a password against a fixed hash, so an unknown login costs the same time as a known one. */
final class DummyPassword
{
    public static function verify(string $plainPassword): void
    {
        // A bcrypt hash of a random password; the cost of the hash in use is what matters, so it is made once per process
        // with the hasher the accounts use, then reused.
        static $hash = null;
        $hash ??= (new NativePasswordHasher())->hash(bin2hex(random_bytes(16)));
        password_verify($plainPassword, $hash);
    }
}
