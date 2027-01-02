<?php

namespace Vereinshafen\Area\Api;

use Vereinshafen\Area\Entity\Area;

interface BelongsToAreaInterface
{
    public function getArea(): Area;
}
