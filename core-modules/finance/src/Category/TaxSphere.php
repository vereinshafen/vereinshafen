<?php

namespace Vereinshafen\Finance\Category;

enum TaxSphere: string
{
    case Ideal = 'ideal';
    case Asset = 'asset';
    case Purpose = 'purpose';
    case Commercial = 'commercial';
}
