<?php

namespace Vereinshafen\Finance\Account;

/** The bank account: the identifier is its IBAN, which the import checks against the file. */
final class BankAccountKind implements AccountKindInterface
{
    public function key(): string
    {
        return AccountKinds::BANK;
    }

    public function label(): string
    {
        return 'account.kinds.bank';
    }

    public function identifierLabel(): string
    {
        return 'account.identifier_label.bank';
    }

    public function identifierHelp(): string
    {
        return 'account.identifier_help.bank';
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
        return true;
    }
}
