<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(MassMailModule::SEND)]
final class ComposeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly MailingService $mailings,
    ) {
    }

    #[Route('/new', name: 'mass_mail_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('@MassMail/new.html.twig', ['draftId' => null]);
    }

    #[Route('/{id}/edit', name: 'mass_mail_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(int $id): Response
    {
        $mailing = $this->entities->find(Mailing::class, $id) ?? throw $this->createNotFoundException();
        if ($mailing->getState() !== MailingState::Draft) {
            return $this->redirectToRoute('mass_mail_show', ['id' => $id]);
        }

        return $this->render('@MassMail/new.html.twig', ['draftId' => $id]);
    }

    #[Route('/{id}/delete', name: 'mass_mail_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('mailing-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        // Only a draft goes; a mailing that was sent in the meantime stays.
        $this->mailings->deleteDraft($id);

        return $this->redirectToRoute('mass_mail_index', [], Response::HTTP_SEE_OTHER);
    }
}
