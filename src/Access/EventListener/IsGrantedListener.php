<?php

namespace Vereinshafen\Access\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Closes every page that does not name exactly one right with #[IsGranted].
 * A user who is logged out is sent to the login, everybody else gets 403.
 */
final class IsGrantedListener
{
    #[AsEventListener(event: 'kernel.controller')]
    public function __invoke(ControllerEvent $event): void
    {
        if ($event->isMainRequest() && count($event->getAttributes(IsGranted::class)) !== 1) {
            throw new AccessDeniedException();
        }
    }
}
