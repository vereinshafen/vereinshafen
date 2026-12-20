<?php

namespace Vereinshafen\Finance\Year;

enum YearRefusal: string
{
    case NotOver = 'not_over';
    case AlreadyClosed = 'already_closed';
}
