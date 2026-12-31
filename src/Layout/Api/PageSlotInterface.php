<?php

namespace Vereinshafen\Layout\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** A block a module puts into a slot of a page of the core or of another module. */
#[AutoconfigureTag]
interface PageSlotInterface
{
    /** The name of the slot, such as "dashboard". */
    public function slot(): string;

    /** The finished HTML of the block, rendered by the module itself. */
    public function html(): string;
}
