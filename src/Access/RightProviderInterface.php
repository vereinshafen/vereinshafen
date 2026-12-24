<?php

namespace Vereinshafen\Core\Access;

interface RightProviderInterface
{
    /** @return iterable<Right> */
    public function rights(): iterable;
}
