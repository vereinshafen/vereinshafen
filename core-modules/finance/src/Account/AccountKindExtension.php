<?php

namespace Vereinshafen\Finance\Account;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** The function `finance_account_kind(key)`: the running kind of a stored key, or null. */
final class AccountKindExtension extends AbstractExtension
{
    public function __construct(private readonly AccountKinds $kinds)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('finance_account_kind', $this->kinds->find(...))];
    }
}
