<?php

namespace Vereinshafen\Example\Member;

use Symfony\Component\Messenger\Attribute\AsMessage;

/** Asks for the remarks of members that no longer exist to be removed. */
#[AsMessage('async')]
final readonly class RemoveOldRemarks
{
}
