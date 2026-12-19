<?php

namespace Vereinshafen\Core\Slot;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('vereinshafen.slot')]
interface SlotContributorInterface
{
    /** @return list<string> */
    public function slots(): array;

    /** @param array<string, mixed> $context */
    public function render(string $slot, array $context): string;
}
