<?php

namespace Vereinshafen\Core\Setup;

/** Dispatched inside the setup transaction, after the administrator and the first area exist. */
final readonly class SetupCompleted
{
    public function __construct(public int $areaId, public ?FirstMember $firstMember = null)
    {
    }
}
