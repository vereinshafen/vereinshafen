<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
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
        // Only the password form: Security::login() (a password change) carries no PasswordCredentials.
        if ($event->getFirewallName() !== 'main' || !$user instanceof PrincipalInterface || !$event->getPassport()->hasBadge(PasswordCredentials::class)) {
            return;
        }

        if ($this->secondFactor->has($user->key())) {
            $state = SecondStep::CODE;
            $route = SecondStep::ROUTE_CODE;
        } elseif ($this->secondFactor->requiredFor($user)) {
            $state = SecondStep::SETUP;
            $route = SecondStep::ROUTE_SETUP;
        } else {
            return;
        }

        $event->getRequest()->getSession()->set(SecondStep::SESSION_KEY, $state);
        $event->setResponse(new RedirectResponse($this->urls->generate($route)));
    }
}
