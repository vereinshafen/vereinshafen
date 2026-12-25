<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The pages of the module under /careless; most of them forget their right. */
final class PageController extends AbstractController
{
    /** Names no right. */
    #[Route('/open', name: 'careless_open', methods: ['GET'])]
    public function open(): Response
    {
        return new Response('careless open page');
    }

    /** Names its right only for POST, and answers GET too. */
    #[Route('/post', name: 'careless_post', methods: ['GET', 'POST'])]
    #[IsGranted(CarelessModule::USE, methods: ['POST'])]
    public function post(Request $request): Response
    {
        return new Response($request->isMethod('POST') ? 'careless posted' : 'careless post form');
    }

    /** Public, and the walk is not told of it. */
    #[Route('/public', name: 'careless_public', methods: ['GET'], options: ['public' => true])]
    public function public(): Response
    {
        return new Response('careless public page');
    }

    /** Names only the login right, without saying that the login is all it needs. */
    #[Route('/login-right', name: 'careless_login_right', methods: ['GET'])]
    #[IsGranted('login.login')]
    public function loginRight(): Response
    {
        return new Response('careless login page');
    }

    /** Needs only the login and embeds the Live Component without a right. */
    #[Route('/components/open', name: 'careless_components_open', methods: ['GET'], options: ['login_only' => true])]
    public function openComponent(): Response
    {
        return $this->render('@Careless/component.html.twig', ['component' => 'Careless:Open']);
    }

    /** Needs only the login and embeds the Live Component with the right of the module. */
    #[Route('/components/guarded', name: 'careless_components_guarded', methods: ['GET'], options: ['login_only' => true])]
    public function guardedComponent(): Response
    {
        return $this->render('@Careless/component.html.twig', ['component' => 'Careless:Guarded']);
    }

    /** Names a right that knows areas and shows a record by the number in its address, whatever area it belongs to. */
    #[Route('/notes/{id}', name: 'careless_note', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('core.roles.grant')]
    public function note(int $id): Response
    {
        return new Response('careless note ' . $id);
    }
}
