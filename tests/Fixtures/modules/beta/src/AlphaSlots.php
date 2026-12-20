<?php

namespace Vereinshafen\Fixture\Beta;

use LogicException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;

final class AlphaSlots implements SlotContributorInterface
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function slots(): array
    {
        return ['alpha.actions', 'alpha.sections'];
    }

    public function render(string $slot, array $context): string
    {
        return match ($slot) {
            'alpha.actions' => sprintf('<a href="#beta" class="btn">%s</a>', $this->translator->trans('action', [], 'beta')),
            'alpha.sections' => sprintf('<section id="beta"><h2>%s</h2></section>', $this->translator->trans('section', [], 'beta')),
            default => throw new LogicException(sprintf('Unexpected slot "%s".', $slot)),
        };
    }
}
