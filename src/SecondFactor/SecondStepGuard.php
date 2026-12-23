<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * While the second step is open, the session reaches the step, the logout and the assets only:
 * pages lead to the step, Live Component requests and sub-requests are refused.
 * Runs after the firewall (priority 8), whose full token the waiting session already has.
 */
#[AsEventListener(event: 'kernel.request', priority: 6)]
final class SecondStepGuard
{
    private const array OPEN_PATHS = ['/assets/', '/_wdt', '/_profiler', '/_error'];

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->hasPreviousSession()) {
            return;
        }
        $state = $request->getSession()->get(SecondStep::SESSION_KEY);
        if ($state !== SecondStep::CODE && $state !== SecondStep::SETUP) {
            return;
        }

        $route = (string) $request->attributes->get('_route', '');
        $path = $request->getPathInfo();
        if ($event->isMainRequest()) {
            if (str_starts_with($route, SecondStep::ROUTE_PREFIX) || $route === 'core_logout') {
                return;
            }
            foreach (self::OPEN_PATHS as $open) {
                if ($path === rtrim($open, '/') || str_starts_with($path, rtrim($open, '/') . '/')) {
                    return;
                }
            }
        }

        if (!$event->isMainRequest() || str_starts_with($path, '/_components/')) {
            $event->setResponse(new Response('', Response::HTTP_FORBIDDEN));

            return;
        }
        $event->setResponse(new RedirectResponse($this->urls->generate($state === SecondStep::SETUP ? SecondStep::ROUTE_SETUP : SecondStep::ROUTE_CODE)));
    }
}
