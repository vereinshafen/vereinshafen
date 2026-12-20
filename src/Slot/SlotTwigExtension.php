<?php

namespace Vereinshafen\Core\Slot;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** {{ slot('name', {...}) }}: what the contributors of the switched-on modules put into the slot, in order. */
final class SlotTwigExtension extends AbstractExtension
{
    /** @param iterable<SlotContributorInterface> $contributors */
    public function __construct(
        #[AutowireIterator('vereinshafen.slot')]
        private readonly iterable $contributors,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('slot', $this->slot(...), ['is_safe' => ['html']])];
    }

    /** @param array<string, mixed> $context */
    public function slot(string $name, array $context = []): string
    {
        $html = '';
        foreach ($this->contributors as $contributor) {
            if (in_array($name, $contributor->slots(), true)) {
                $html .= $contributor->render($name, $context);
            }
        }

        return $html;
    }
}
