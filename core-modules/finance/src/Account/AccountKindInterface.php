<?php

namespace Vereinshafen\Finance\Account;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** An account kind; a tagged service. A module adds one (FIN-24). */
#[AutoconfigureTag('finance.account_kind')]
interface AccountKindInterface
{
    /** Lower-case letters, digits and `_`, at most 20 characters; stored in finance__account.kind, never changed. A fixed string: the container build reads it without the constructor. */
    public function key(): string;

    /** Translation key of the kind's name, in translationDomain(). */
    public function label(): string;

    /** Translation key of the label of the identifier field. */
    public function identifierLabel(): string;

    /** Translation key of the help text of the identifier field. */
    public function identifierHelp(): string;

    public function translationDomain(): string;

    /** Null, or the translation key (in translationDomain()) of the reason; called only for a non-empty identifier as AccountService::normalise() gives it. */
    public function checkIdentifier(string $identifier): ?string;

    public function importsFiles(): bool;
}
