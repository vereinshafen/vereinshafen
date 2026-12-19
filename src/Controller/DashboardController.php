<?php

namespace Vereinshafen\Core\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'core_dashboard')]
    public function dashboard(): Response
    {
        return $this->render('dashboard.html.twig');
    }
}
