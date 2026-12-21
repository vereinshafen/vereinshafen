<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Vereinshafen\Core\Kernel;

/** The request that finds a module held starts its take-over; otherwise failed ones are looked at again. Shows the visitor nothing. */
#[AsEventListener(event: 'kernel.request', priority: 128)]
final class TakeOverListener
{
    public function __construct(
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly ModuleTakeOverStart $start,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $held = $this->kernel->heldModules();
        if ($held !== []) {
            $this->start->start($held);
        } else {
            $this->start->retryChanged();
        }
    }
}
