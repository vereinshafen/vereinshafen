<?php

namespace Vereinshafen\Fixture\TestNotes;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The page /testnotes: a form for a new note above the list of all notes. */
#[IsGranted(TestnotesModule::USE)]
final class NoteController extends AbstractController
{
    #[Route('', name: 'testnotes_index', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(NoteType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{text: string} $data */
            $data = $form->getData();
            $entityManager->persist(new Note($data['text']));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('note.saved', [], 'testnotes'));

            return $this->redirectToRoute('testnotes_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('@Testnotes/index.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
