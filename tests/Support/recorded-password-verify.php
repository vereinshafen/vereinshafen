<?php

namespace Vereinshafen\Core\Security
{
    /**
     * Records every password the security code of the core verifies against a hash, then verifies it as PHP does.
     * Defined before any test runs, so calls from this namespace reach it instead of the function of PHP.
     */
    function password_verify(string $password, string $hash): bool
    {
        \Vereinshafen\Core\Tests\Security\LoginTest::$verified[] = $password;
        $verify = 'password_verify';

        return $verify($password, $hash);
    }
}

namespace Vereinshafen\Core\Install
{
    /**
     * Records every password the update page verifies against a hash (in the file UpdatePageTest::$checks names, when
     * set), then verifies it as PHP does. Defined before any test runs, so calls from this namespace reach it.
     */
    function password_verify(string $password, string $hash): bool
    {
        $checks = \Vereinshafen\Core\Tests\Install\UpdatePageTest::$checks;
        if ($checks !== null) {
            file_put_contents($checks, "checked\n", FILE_APPEND | LOCK_EX);
        }
        $verify = 'password_verify';

        return $verify($password, $hash);
    }
}
