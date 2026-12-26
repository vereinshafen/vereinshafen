<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\File\FileDownload;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Security\PrincipalNames;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

#[IsGranted(MassMailModule::SEND)]
final class MailingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly MailingService $mailings,
        private readonly MailingAttachments $attachments,
        private readonly FileDownload $downloads,
        private readonly TranslatorInterface $translator,
        private readonly PrincipalNames $names,
        private readonly InputRules $rules,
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

        $counts = ['queued' => 0, 'sent' => 0, 'failed' => 0, 'no_address' => 0, 'unclear' => 0, 'unsent' => 0];
        $recipients = [];
        foreach ($this->entities->getRepository(Recipient::class)->findBy(['mailing' => $mailing], ['id' => 'ASC']) as $recipient) {
            $state = $recipient->getState()->value;
            ++$counts[$state];
            $recipients[] = ['name' => $recipient->getName(), 'email' => $recipient->getEmail(), 'state' => $state];
        }

        return $this->render('@MassMail/show.html.twig', ['mailing' => $mailing, 'counts' => $counts, 'recipients' => $recipients, 'attachments' => $this->attachments->of($id), 'createdBy' => $this->names->of($mailing->getCreatedBy())]);
    }

    #[Route('/{id}/attachments/{file}', name: 'mass_mail_attachment', requirements: ['id' => '\d+', 'file' => '\d+'], methods: ['GET'])]
    public function attachment(int $id, int $file): Response
    {
        $belongs = array_filter($this->attachments->of($id), static fn(StoredFile $stored): bool => $stored->getId() === $file) !== [];
        if (!$belongs) {
            throw $this->createNotFoundException();
        }
        try {
            return $this->downloads->response($file, 'mass_mail');
        } catch (FileUnavailableException) {
            throw $this->createNotFoundException();
        }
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
        try {
            $result = $this->mailings->send($id);
        } catch (InputRefusedException $refusal) {
            foreach ($refusal->fields as $messages) {
                foreach ($messages as $message) {
                    $this->addFlash('danger', $this->rules->text($message));
                }
            }

            return $this->redirectToRoute('mass_mail_index', [], Response::HTTP_SEE_OTHER);
        }
        if ($result === SendResult::NoRecipients) {
            $this->addFlash('danger', $this->translator->trans('mailing.no_recipients', [], 'mass_mail'));

            return $this->redirectToRoute('mass_mail_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('mass_mail_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/stop', name: 'mass_mail_stop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function stop(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('mailing-stop-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->entities->find(Mailing::class, $id) === null) {
            throw $this->createNotFoundException();
        }
        $this->mailings->stop($id);

        return $this->redirectToRoute('mass_mail_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/remove', name: 'mass_mail_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('mailing-remove-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->entities->find(Mailing::class, $id) === null) {
            throw $this->createNotFoundException();
        }
        if (!$this->mailings->delete($id)) {
            return $this->redirectToRoute('mass_mail_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('mass_mail_index', [], Response::HTTP_SEE_OTHER);
    }
}
