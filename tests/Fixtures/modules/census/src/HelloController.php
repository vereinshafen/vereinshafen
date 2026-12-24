<?php

namespace Vereinshafen\Fixture\Census;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The public page /census/hello. */
final class HelloController extends AbstractController
{
    #[Route('/hello', name: 'census_hello', methods: ['GET'], options: ['public' => true])]
    public function hello(): Response
    {
        return new Response('Hello');
    }
}
