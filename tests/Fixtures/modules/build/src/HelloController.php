<?php

namespace Vereinshafen\Fixture\Build;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The page /build/hello, for an account with the right of the module. */
final class HelloController extends AbstractController
{
    #[Route('/hello', name: 'build_hello', methods: ['GET'])]
    #[IsGranted(BuildModule::USE)]
    public function hello(): Response
    {
        return new Response('Hello from build');
    }
}
