<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Settings\SettingsContributorInterface;

/** A settings card that checks no token and saves whatever it is sent. */
final class CarelessCard implements SettingsContributorInterface
{
    public const string KEY = 'careless.card';

    /** How often handle() ran in this process; a test sets it back to 0. */
    public static int $handled = 0;

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function right(): string
    {
        return CarelessModule::USE;
    }

    public function render(): string
    {
        return sprintf(
            '<div class="card" id="careless-card"><div class="card-body"><label class="form-label" for="careless-note">%s</label><input class="form-control" id="careless-note" type="text" name="careless_note" value=""></div></div>',
            htmlspecialchars($this->translator->trans('card.note', [], 'careless')),
        );
    }

    public function handle(Request $request): bool
    {
        ++self::$handled;

        return true;
    }
}
