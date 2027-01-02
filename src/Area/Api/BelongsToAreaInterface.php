<?php

namespace Vereinshafen\Area\Api;

use Vereinshafen\Area\Entity\Area;

/**
 * A record of a module that lies in one area implements this, so that `RightVoter` checks a right on the record
 * against the grants of that area. A record that does not implement it is reached only by grants everywhere.
 */
interface BelongsToAreaInterface
{
    public function getArea(): Area;
}
