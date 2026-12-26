<?php

namespace Vereinshafen\Finance\Account;

/** The cash box: an optional identifier for the overview, no file import. */
final class CashAccountKind implements AccountKindInterface
{
    public function key(): string
    {
        return AccountKinds::CASH;
    }

    public function label(): string
    {
        return 'account.kinds.cash';
    }

    public function identifierLabel(): string
    {
        return 'account.identifier_label.cash';
    }

    public function identifierHelp(): string
    {
        return 'account.identifier_help.cash';
    }

    public function translationDomain(): string
    {
        return 'finance';
    }

    public function checkIdentifier(string $identifier): ?string
    {
        return null;
    }

    public function importsFiles(): bool
    {
        return false;
    }
}
