<?php

namespace Vereinshafen\Copied\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PageController extends AbstractController
{
    #[IsGranted('ROLE_USER')]
    #[Route('/copied', name: 'copied_page')]
    public function show(): Response
    {
        return $this->render('@CopiedModule/page.html.twig');
    }
}
