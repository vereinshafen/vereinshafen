<?php

namespace Vereinshafen\Finance\Account;

enum AccountKind: string
{
    case Bank = 'bank';
    case Paypal = 'paypal';
    case Cash = 'cash';
}
