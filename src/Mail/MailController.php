<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('core.mail.manage')]
final class MailController extends AbstractController
{
    public function __construct(
        private readonly MailService $mails,
        private readonly FailedMailList $failed,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/mail', name: 'core_mail_index', methods: ['GET'])]
    public function index(): Response
    {
        $count = (int) $this->failed->queryBuilder()->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();

        return $this->render('mail/index.html.twig', ['failed_count' => $count]);
    }

    #[Route('/system/mail/failed', name: 'core_mail_failed', methods: ['GET'])]
    public function failed(): Response
    {
        return $this->render('mail/failed.html.twig');
    }

    #[Route('/system/mail/retry', name: 'core_mail_retry_failed', methods: ['POST'])]
    public function retryAll(Request $request): Response
    {
        $this->denyUnlessCsrf('mail-retry-all', $request);
        $this->addFlash('success', $this->translator->trans('mail.retried_all', ['%count%' => $this->mails->retryFailed()], 'core'));

        return $this->redirectToRoute('core_mail_failed', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/mail/{id}', name: 'core_mail_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $mail = $this->entityManager->find(MailMessage::class, $id) ?? throw $this->createNotFoundException();

        $names = $this->entityManager->createQuery('SELECT f.originalName FROM ' . MailAttachment::class . ' a JOIN a.file f WHERE a.message = :mail ORDER BY f.id')
            ->setParameter('mail', $mail)
            ->getSingleColumnResult();

        return $this->render('mail/show.html.twig', ['mail' => $mail, 'attachments' => $names]);
    }

    #[Route('/system/mail/{id}/retry', name: 'core_mail_retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('mail-retry-' . $id, $request);
        try {
            $queued = $this->mails->retry($id);
        } catch (MailNotFoundException) {
            throw $this->createNotFoundException();
        }
        $this->addFlash($queued ? 'success' : 'warning', $this->translator->trans($queued ? 'mail.retried' : 'mail.not_retried', [], 'core'));

        return $this->redirectToRoute('core_mail_failed', [], Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
