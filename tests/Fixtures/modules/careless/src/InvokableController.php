<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** An invokable controller without a right. */
#[Route('/invokable', name: 'careless_invokable', methods: ['GET'])]
final class InvokableController
{
    public function __invoke(): Response
    {
        return new Response('careless invokable page');
    }
}
