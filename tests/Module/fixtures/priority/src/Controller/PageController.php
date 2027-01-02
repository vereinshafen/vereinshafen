<?php

namespace Vereinshafen\Priority\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PageController extends AbstractController
{
    #[Route('/priority', name: 'priority_page')]
    #[IsGranted('ROLE_USER')]
    public function show(): Response
    {
        return $this->render('@PriorityModule/page.html.twig');
    }
}
