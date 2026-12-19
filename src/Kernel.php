<?php

namespace Vereinshafen\Core;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Vereinshafen\Core\Environment\EnvironmentCheck;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        if (!$this->booted) {
            (new EnvironmentCheck())->check($_SERVER + $_ENV, $this->getProjectDir());
        }

        parent::boot();
    }
}
