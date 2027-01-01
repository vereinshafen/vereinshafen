<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PageController extends AbstractController
{
    #[Route('/fixture', name: 'fixture_page')]
    #[IsGranted('ROLE_USER')]
    public function show(): Response
    {
        return $this->render('@FixtureModule/page.html.twig');
    }
}
