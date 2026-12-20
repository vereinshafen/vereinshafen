<?php

namespace Vereinshafen\Fixture\Alpha;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The pages /alpha and /alpha/new; neither needs the table of the module. */
#[IsGranted(AlphaModule::USE)]
final class ItemController extends AbstractController
{
    #[Route('', name: 'alpha_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('@Alpha/index.html.twig');
    }

    #[Route('/new', name: 'alpha_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(ItemType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->addFlash('success', $translator->trans('saved', [], 'alpha'));

            return $this->redirectToRoute('alpha_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('@Alpha/new.html.twig', ['form' => $form]);
    }
}
