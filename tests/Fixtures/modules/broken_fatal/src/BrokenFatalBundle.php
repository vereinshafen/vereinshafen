<?php

namespace Vereinshafen\Fixture\BrokenFatal;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/** Cannot be compiled: PHP ends with a fatal error as soon as the class is loaded. */
final class BrokenFatalBundle extends AbstractBundle
{
    abstract public function missing(): void;
}
