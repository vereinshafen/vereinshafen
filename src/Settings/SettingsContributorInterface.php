<?php

namespace Vereinshafen\Core\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;

/** A card of the system settings page with its own form; it shows and saves only for a principal that holds its right. */
#[AutoconfigureTag('vereinshafen.settings')]
interface SettingsContributorInterface
{
    public function key(): string;

    /** The right the principal needs to see and save the card. */
    public function right(): string;

    /** The HTML of the card. */
    public function render(): string;

    /** Saves the card's form when the request carries it; true when it did. */
    public function handle(Request $request): bool;
}
