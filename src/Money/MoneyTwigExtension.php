<?php

namespace Vereinshafen\Core\Money;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/** The filter `euro`: cents to "1.234,56 €". */
final class MoneyTwigExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('euro', static fn(int $cents): string => (new Euro($cents))->format())];
    }
}
