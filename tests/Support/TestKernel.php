<?php

namespace Vereinshafen\Core\Tests\Support;

use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleSourceInterface;

/** The application of the module tests: its modules come from folders instead of Composer. */
final class TestKernel extends Kernel
{
    public function moduleSource(): ModuleSourceInterface
    {
        return new FolderModuleSource($this->getProjectDir(), $this->dataDir());
    }
}
