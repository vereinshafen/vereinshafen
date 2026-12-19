<?php

namespace Vereinshafen\Core\Validation;

use DomainException;

/** A name of an area or role was refused; the reason is one of the constants. */
final class InvalidNameException extends DomainException
{
    public const string BLANK = 'blank';
    public const string TOO_LONG = 'too_long';
    public const string TAKEN = 'taken';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid name: ' . $reason);
    }

    /** Translation key in domain core. */
    public function translationKey(): string
    {
        return 'validation.name.' . $this->reason;
    }
}
