<?php

namespace Vereinshafen\Core\Setup;

/** The first member typed on the second setup page; the password only as a hash. */
final readonly class FirstMember
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $passwordHash,
    ) {
    }
}
