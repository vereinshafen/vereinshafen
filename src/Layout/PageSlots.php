<?php

namespace Vereinshafen\Layout;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;
use Vereinshafen\Layout\Api\PageSlotInterface;

final class PageSlots
{
    /**
     * @param iterable<PageSlotInterface> $slots
     */
    public function __construct(
        #[AutowireIterator(PageSlotInterface::class)]
        private readonly iterable $slots
    ) {
    }

    /**
     * @return string the HTML of every block in the slot, in the order of the collection
     */
    #[AsTwigFunction('page_slot', isSafe: ['html'])]
    public function html(string $name): string
    {
        $html = '';
        foreach ($this->slots as $slot) {
            if ($slot->slot() === $name) {
                $html .= $slot->html();
            }
        }

        return $html;
    }
}
