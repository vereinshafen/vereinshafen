<?php

namespace Vereinshafen\Copied\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PageController extends AbstractController
{
    #[Route('/copied', name: 'copied_page')]
    public function show(): Response
    {
        return $this->render('@CopiedModule/page.html.twig');
    }
}
