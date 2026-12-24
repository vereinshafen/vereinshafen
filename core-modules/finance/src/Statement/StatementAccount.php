<?php

namespace Vereinshafen\Finance\Statement;

use Vereinshafen\Finance\Account\AccountKind;

/** Opening + income + expenses + transfers = closing; income and expenses by the sign of the account's own bookings. */
final readonly class StatementAccount
{
    public function __construct(
        public int $accountId,
        public string $name,
        public AccountKind $kind,
        public int $openingCents,
        public int $incomeCents,
        public int $expenseCents,
        public int $transferCents,
        public int $closingCents,
    ) {
    }
}
