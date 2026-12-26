<?php

namespace Vereinshafen\Fixture\Ledger;

use Vereinshafen\Finance\Account\AccountKindInterface;

/** An account kind of an extension: a ledger numbered with digits only, which takes files of LedgerLinesFormat. */
final class LedgerAccountKind implements AccountKindInterface
{
    public function key(): string
    {
        return 'ledger';
    }

    public function label(): string
    {
        return 'kind.label';
    }

    public function identifierLabel(): string
    {
        return 'kind.identifier';
    }

    public function identifierHelp(): string
    {
        return 'kind.identifier_help';
    }

    public function translationDomain(): string
    {
        return 'ledger';
    }

    public function checkIdentifier(string $identifier): ?string
    {
        return ctype_digit($identifier) ? null : 'kind.identifier_digits';
    }

    public function importsFiles(): bool
    {
        return true;
    }
}
