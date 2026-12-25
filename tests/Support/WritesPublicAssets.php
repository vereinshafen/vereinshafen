<?php

namespace Vereinshafen\Core\Tests\Support;

use Attribute;

/**
 * The tests of the class create or remove public/assets of the checkout (the product fixes the place). They run one at
 * a time across all workers of a run; PublicAssetsExtension holds the lock for each of them.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class WritesPublicAssets
{
}
