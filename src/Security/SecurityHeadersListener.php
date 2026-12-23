<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Sets the security headers on every main response, error pages included. */
#[AsEventListener(event: 'kernel.response')]
final class SecurityHeadersListener
{
    /** @param array<string, list<string>> $sources */
    public function __construct(private readonly CspNonce $nonce, #[Autowire('%vereinshafen.modules.sources%')] private readonly array $sources = [])
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        foreach (SecurityHeaders::forPage($event->getRequest()->isSecure(), $this->nonce->get(), $this->sources) as $name => $value) {
            $event->getResponse()->headers->set($name, $value);
        }
        header_remove('X-Powered-By');
    }
}
