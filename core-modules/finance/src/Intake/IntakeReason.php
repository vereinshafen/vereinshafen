<?php

namespace Vereinshafen\Finance\Intake;

enum IntakeReason: string
{
    case BeforeOpening = 'before_opening';
    case ClosedYear = 'closed_year';
    case ExternalIdTooLong = 'external_id_too_long';
    case ZeroAmount = 'zero_amount';
}
