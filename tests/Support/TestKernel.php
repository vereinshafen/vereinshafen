<?php

namespace Vereinshafen\Core\Tests\Support;

use Vereinshafen\Core\Kernel;

/** The application of the module tests: its delivered modules are in the data directory, so a test chooses them. */
final class TestKernel extends Kernel
{
    protected function deliveredDir(): string
    {
        return $this->dataDir() . '/delivered';
    }
}
