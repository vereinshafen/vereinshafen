<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** A Live Component with the right of the module. */
#[AsLiveComponent('Careless:Guarded', template: '@Careless/components/guarded.html.twig')]
#[IsGranted(CarelessModule::USE)]
final class GuardedPanel
{
    use DefaultActionTrait;
}
