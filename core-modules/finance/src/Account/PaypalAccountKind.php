<?php

namespace Vereinshafen\Finance\Account;

/** The PayPal account: the identifier is its address, for the overview only. */
final class PaypalAccountKind implements AccountKindInterface
{
    public function key(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'account.kinds.paypal';
    }

    public function identifierLabel(): string
    {
        return 'account.identifier_label.paypal';
    }

    public function identifierHelp(): string
    {
        return 'account.identifier_help.paypal';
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
