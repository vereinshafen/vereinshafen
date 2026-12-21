<?php

namespace Vereinshafen\Core\Role;

use Vereinshafen\Core\Access\AreaSelection;

/** A role an actor may grant, with the areas it may be granted for. */
final readonly class GrantOption
{
    public function __construct(public Role $role, public AreaSelection $areas, public bool $needsArea)
    {
    }
}
