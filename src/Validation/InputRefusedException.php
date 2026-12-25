<?php

namespace Vereinshafen\Core\Validation;

use InvalidArgumentException;

/**
 * Input a service refuses, per field: the field names are those of the form that offers the input
 * (a field the form lacks is shown at the form itself). Extends InvalidArgumentException, so callers
 * that caught the old refusal of AdminPassword keep working.
 */
final class InputRefusedException extends InvalidArgumentException
{
    /** @param array<string, non-empty-list<RefusedMessage>> $fields */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Input refused: ' . implode(', ', array_keys($fields)));
    }

    /** @return list<RefusedMessage> */
    public function of(string $field): array
    {
        return $this->fields[$field] ?? [];
    }
}
