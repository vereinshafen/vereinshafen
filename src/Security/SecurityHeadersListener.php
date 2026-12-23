<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Sets the security headers on every main response, error pages included. */
#[AsEventListener(event: 'kernel.response')]
final class SecurityHeadersListener
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        foreach (SecurityHeaders::forPage($event->getRequest()->isSecure()) as $name => $value) {
            $event->getResponse()->headers->set($name, $value);
        }
        header_remove('X-Powered-By');
    }
}
