<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Fixture\Form\NoteType;

final class FormController extends AbstractController
{
    #[Route('/fixture/form', name: 'fixture_form')]
    #[IsGranted('ROLE_USER')]
    public function form(Request $request): Response
    {
        $form = $this->createForm(NoteType::class)->handleRequest($request);

        return $this->render('@FixtureModule/form.html.twig', ['form' => $form]);
    }
}
