<?php

namespace Vereinshafen\Members;

use DomainException;

/** Status, rank or choice still in use. */
final class InUseException extends DomainException
{
    public function __construct(public readonly int $members)
    {
        parent::__construct(sprintf('In use by %d members.', $members));
    }
}
