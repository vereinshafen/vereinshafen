<?php

namespace Vereinshafen\Finance\Import;

use RuntimeException;

final class ImportRefusedException extends RuntimeException
{
    public function __construct(public readonly ImportRefusal $refusal)
    {
        parent::__construct('Import refused: ' . $refusal->value);
    }
}
