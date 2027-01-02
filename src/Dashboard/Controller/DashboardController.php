<?php

namespace Vereinshafen\Dashboard\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'dashboard')]
    #[IsGranted('ROLE_USER')]
    public function __invoke(): Response
    {
        return $this->render('dashboard/index.html.twig');
    }
}
