<?php

namespace Vereinshafen\Layout\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StartController extends AbstractController
{
    #[Route('/', name: 'start')]
    public function __invoke(): Response
    {
        return $this->render('layout/start.html.twig');
    }
}
