<?php

// Handles one request to the URL given as the second argument, on the modules
// folder given as the first, and prints the cookies of the response, one per
// line. A listener starts a session in every request. Runs as a process of
// its own, where no output has been sent yet, so the native session storage
// of the dev environment sets the cookie as the product does. Started by
// SessionCookieTest::testSEC_01.

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Vereinshafen\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$kernel = new Kernel('dev', true, $_SERVER['argv'][1]);
$kernel->boot();
// After the session listener (128), before the routing (32): the session
// starts whatever page is asked for.
$kernel->getContainer()->get('event_dispatcher')->addListener(
    KernelEvents::REQUEST,
    static fn (RequestEvent $event) => $event->getRequest()->getSession()->set('started', true),
    64,
);

$request = Request::create($_SERVER['argv'][2]);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

foreach ($response->headers->getCookies() as $cookie) {
    echo $cookie, "\n";
}
