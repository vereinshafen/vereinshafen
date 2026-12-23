<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/** A login with an address that has no account still costs one password check, so the time does not tell. */
#[AsEventListener]
final class UnknownLoginListener
{
    public function __invoke(LoginFailureEvent $event): void
    {
        if (!$event->getException() instanceof UserNotFoundException && !$event->getException()->getPrevious() instanceof UserNotFoundException) {
            return;
        }
        $password = $event->getRequest()->request->get('_password');
        if (is_string($password) && $password !== '') {
            DummyPassword::verify($password);
        }
    }
}
