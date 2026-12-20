<?php

namespace Vereinshafen\Example;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The page /example/about, open without login: what the module is, nothing of the installation. */
final class AboutController extends AbstractController
{
    #[Route('/about', name: 'example_about', methods: ['GET'], options: ['public' => true])]
    public function about(): Response
    {
        return $this->render('@Example/about.html.twig');
    }
}
