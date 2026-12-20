<?php

namespace Vereinshafen\Finance\Intake;

enum IntakeReason: string
{
    case BeforeOpening = 'before_opening';
    case ClosedYear = 'closed_year';
    case ZeroAmount = 'zero_amount';
}
