<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailState;

#[IsGranted(MassMailModule::SEND)]
final class MailingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly MailingService $mailings,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'mass_mail_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('@MassMail/index.html.twig');
    }

    #[Route('/{id}', name: 'mass_mail_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $mailing = $this->entities->find(Mailing::class, $id) ?? throw $this->createNotFoundException();
        if ($mailing->getState() === MailingState::Draft) {
            return $this->redirectToRoute('mass_mail_edit', ['id' => $id]);
        }

        $rows = $this->entities->createQuery('SELECT r AS recipient, m.state AS mailState FROM ' . Recipient::class . ' r LEFT JOIN ' . MailMessage::class . ' m WITH m.id = r.mailMessageId WHERE r.mailing = :mailing ORDER BY r.id')
            ->setParameter('mailing', $mailing)
            ->getResult();
        $counts = ['queued' => 0, 'sent' => 0, 'failed' => 0, 'no_address' => 0, 'unclear' => 0];
        $recipients = [];
        foreach ($rows as $row) {
            $recipient = $row['recipient'];
            $state = $recipient->getState()->value;
            // A mail that stays in "sending" has an unknown outcome; the tracker marks its recipient as failed.
            if ($recipient->getState() === RecipientState::Failed && $row['mailState'] === MailState::Sending) {
                $state = 'unclear';
            }
            ++$counts[$state];
            $recipients[] = ['name' => $recipient->getName(), 'email' => $recipient->getEmail(), 'state' => $state];
        }

        return $this->render('@MassMail/show.html.twig', ['mailing' => $mailing, 'counts' => $counts, 'recipients' => $recipients]);
    }

    #[Route('/{id}/send', name: 'mass_mail_send', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function send(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('mailing-send-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->entities->find(Mailing::class, $id) === null) {
            throw $this->createNotFoundException();
        }
        if ($this->mailings->send($id) === SendResult::NoRecipients) {
            $this->addFlash('danger', $this->translator->trans('mailing.no_recipients', [], 'mass_mail'));

            return $this->redirectToRoute('mass_mail_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('mass_mail_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
