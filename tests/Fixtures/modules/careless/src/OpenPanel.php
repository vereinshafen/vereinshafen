<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** A Live Component that names no right. */
#[AsLiveComponent('Careless:Open', template: '@Careless/components/open.html.twig')]
final class OpenPanel
{
    use DefaultActionTrait;
}
