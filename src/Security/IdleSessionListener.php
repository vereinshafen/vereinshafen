<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/** Ends a session that was idle for more than two hours; the garbage collection only cleans up. */
#[AsEventListener(event: 'kernel.request', priority: 20)]
final class IdleSessionListener
{
    private const int IDLE_LIMIT = 7200;

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();
        $session->start();
        if (time() - $session->getMetadataBag()->getLastUsed() > self::IDLE_LIMIT) {
            $session->invalidate();
        }
    }
}
