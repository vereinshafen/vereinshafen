<?php

namespace Vereinshafen\Layout\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The one content security policy of every page: scripts only from the
 * installation or with the nonce of the request, images from the installation
 * or as data:.
 */
final class ContentSecurityPolicyListener
{
    // Before the routing, so that the page of an error carries a nonce too.
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
    public function createNonce(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set('csp_nonce', base64_encode(random_bytes(16)));
        }
    }

    // After ErrorListener::removeCspHeader() (-128), which clears the header of error pages in debug.
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -200)]
    public function setHeader(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $nonce = $event->getRequest()->attributes->get('csp_nonce');
            $policy = "default-src 'self'; script-src 'self' 'nonce-$nonce'; img-src 'self' data:; "
                . "object-src 'none'; base-uri 'self'";
            $event->getResponse()->headers->set('Content-Security-Policy', $policy);
        }
    }
}
