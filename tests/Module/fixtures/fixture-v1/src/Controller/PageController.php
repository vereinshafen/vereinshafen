<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PageController extends AbstractController
{
    #[Route('/fixture', name: 'fixture_page')]
    public function show(): Response
    {
        return $this->render('@FixtureModule/page.html.twig');
    }
}
