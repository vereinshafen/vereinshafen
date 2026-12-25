<?php

namespace Vereinshafen\Core\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;

/**
 * A card of the system settings page; it shows and saves only for a principal that holds its right.
 * The core wraps the fields of a card in its form (POST, multipart) with the hidden fields `_card`
 * (the key) and `_token` (CSRF token id `settings-<key>`) and checks the token before handle() runs.
 */
#[AutoconfigureTag('vereinshafen.settings')]
interface SettingsContributorInterface
{
    public function key(): string;

    /** The right the principal needs to see and save the card. */
    public function right(): string;

    /** The fields of the card, without a form element. */
    public function render(): string;

    /** Saves the card; called only for the card named by `_card`, after the token was checked. True when it saved. */
    public function handle(Request $request): bool;
}
