<?php

namespace Vereinshafen\Finance\Account;

use Symfony\Contracts\Translation\TranslatorInterface;

/** The account kinds of the running modules. */
final class AccountKinds
{
    public const string BANK = 'bank';
    public const string CASH = 'cash';

    /** @var array<string, AccountKindInterface> */
    private array $byKey = [];

    /** @param iterable<AccountKindInterface> $kinds the services tagged finance.account_kind */
    public function __construct(iterable $kinds, private readonly TranslatorInterface $translator)
    {
        foreach ($kinds as $kind) {
            $this->byKey[$kind->key()] = $kind;
        }
    }

    /** @return list<AccountKindInterface> by translated label */
    public function all(): array
    {
        $kinds = array_values($this->byKey);
        $names = array_map(fn(AccountKindInterface $kind): string => $this->translator->trans($kind->label(), [], $kind->translationDomain()), $kinds);
        array_multisort(array_map('mb_strtolower', $names), SORT_STRING, $kinds);

        return $kinds;
    }

    public function find(string $key): ?AccountKindInterface
    {
        return $this->byKey[$key] ?? null;
    }
}
