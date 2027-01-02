<?php

namespace Vereinshafen\Packages\Controller;

use Acme\Greeting\Greeting;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PageController extends AbstractController
{
    #[Route('/packages', name: 'packages_page')]
    #[IsGranted('ROLE_USER')]
    public function show(): Response
    {
        return new Response(Greeting::text());
    }
}
