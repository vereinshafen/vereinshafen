<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Vereinshafen\Core\Security\PrincipalInterface;

/** After the password of the login form: an account with a factor, or one that must set one up, goes to the second step. */
#[AsEventListener]
final class SecondStepListener
{
    public function __construct(
        private readonly SecondFactor $secondFactor,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($event->getFirewallName() !== 'main' || !$user instanceof PrincipalInterface) {
            return;
        }

        $session = $event->getRequest()->getSession();
        if ($this->secondFactor->has($user->key())) {
            $state = SecondStep::CODE;
            $route = SecondStep::ROUTE_CODE;
        } elseif ($this->secondFactor->requiredFor($user)) {
            $state = SecondStep::SETUP;
            $route = SecondStep::ROUTE_SETUP;
        } else {
            $session->remove(SecondStep::SESSION_KEY);

            return;
        }

        $session->set(SecondStep::SESSION_KEY, $state);
        $event->setResponse(new RedirectResponse($this->urls->generate($route)));
    }
}
