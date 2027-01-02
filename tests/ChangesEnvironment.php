<?php

namespace Vereinshafen\Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * For KernelTestCase: changes environment variables for the kernel booted next, and sets them back after the test.
 */
trait ChangesEnvironment
{
    /** @var array<string, ?string> the values before the test, null for an unset variable */
    private array $originalEnvironment = [];

    /**
     * Changes an environment variable for this test; null unsets it.
     */
    private function setEnvironmentVariable(string $name, ?string $value): void
    {
        if (!array_key_exists($name, $this->originalEnvironment)) {
            $original = getenv($name);
            $this->originalEnvironment[$name] = $original === false ? null : $original;
        }
        self::putEnvironmentVariable($name, $value);
    }

    #[After]
    protected function restoreEnvironment(): void
    {
        foreach ($this->originalEnvironment as $name => $value) {
            self::putEnvironmentVariable($name, $value);
        }
        $this->originalEnvironment = [];
    }

    private static function putEnvironmentVariable(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }
}
