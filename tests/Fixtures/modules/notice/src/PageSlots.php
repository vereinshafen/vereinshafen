<?php

namespace Vereinshafen\Fixture\Notice;

use LogicException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** A fixed block below the login form and a fixed notice above every page. */
final class PageSlots implements SlotContributorInterface
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function slots(): array
    {
        return ['core.login', 'core.notice'];
    }

    public function render(string $slot, array $context): string
    {
        return match ($slot) {
            'core.login' => sprintf('<div id="notice-login">%s</div>', $this->translator->trans('login_block', [], 'notice')),
            'core.notice' => sprintf('<div id="notice-banner" class="alert alert-info">%s</div>', $this->translator->trans('banner', [], 'notice')),
            default => throw new LogicException(sprintf('Unexpected slot "%s".', $slot)),
        };
    }
}
