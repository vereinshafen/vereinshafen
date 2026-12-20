<?php

namespace Vereinshafen\Finance\Intake;

/** Dispatched after a commit, also when it added no booking. */
final readonly class BookingsImported
{
    public function __construct(public int $intakeId)
    {
    }
}
