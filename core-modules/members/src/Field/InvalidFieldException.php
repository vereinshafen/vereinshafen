<?php

namespace Vereinshafen\Members\Field;

use DomainException;

/** A field was refused; the reason is one of the constants. */
final class InvalidFieldException extends DomainException
{
    public const string NO_OPTIONS = 'no_options';
    public const string DUPLICATE_OPTION = 'duplicate_option';
    public const string TOO_MANY_LISTED = 'too_many_listed';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid field: ' . $reason);
    }

    /** Translation key in domain members. */
    public function translationKey(): string
    {
        return 'field.error.' . $this->reason;
    }
}
