<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\Admin;

#[IsGranted('core.mail.manage')]
final class MailFrameController extends AbstractController
{
    public function __construct(
        private readonly MailFrameStore $frames,
        private readonly MailService $mails,
        private readonly MailTester $tester,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/mail/frame', name: 'core_mail_frame', methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        $frame = $this->frames->frame();
        $user = $this->getUser();
        $form = $this->createForm(MailFrameType::class, ['head' => $frame->head, 'foot' => $frame->foot, 'recipient' => $user instanceof Admin ? $user->getEmail() : '']);
        $form->handleRequest($request);
        $preview = null;
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{head: string, foot: string, logo: UploadedFile|null, recipient: string} $data */
            $data = $form->getData();
            $unsaved = new MailFrame($data['head'], $data['foot']);
            $subject = $this->translator->trans('mail.frame.sample_subject', [], 'core');
            $sample = $this->translator->trans('mail.frame.sample', [], 'core');
            $action = (string) $request->request->get('action');
            if (!$this->placeholdersAreFine($form, $unsaved)) {
                // Named at the field below.
            } elseif ($action === 'preview') {
                $preview = $this->mails->preview($subject, $sample, $unsaved);
            } elseif ($action === 'test') {
                try {
                    $outcome = $this->tester->send(new MailAddress($data['recipient']), $subject, $sample, [], $unsaved);
                    $this->addFlash($outcome->type, $outcome->message);
                } catch (InvalidMailAddressException) {
                    $form->get('recipient')->addError(new FormError($this->translator->trans('mail.settings.recipient_invalid', [], 'core')));
                }
            } else {
                try {
                    if ($data['logo'] !== null) {
                        $this->frames->saveLogo($data['logo']);
                    }
                    $this->frames->save($unsaved);
                    $this->addFlash('success', $this->translator->trans('mail.frame.saved', [], 'core'));

                    return $this->redirectToRoute('core_mail_frame', [], Response::HTTP_SEE_OTHER);
                } catch (InvalidLogoException) {
                    $form->get('logo')->addError(new FormError($this->translator->trans('mail.frame.logo_invalid', [], 'core')));
                }
            }
        }
        $status = $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('mail/frame_page.html.twig', ['form' => $form, 'preview' => $preview, 'hasLogo' => $this->frames->logo() !== null], new Response(null, $status));
    }

    /**
     * Head and foot have no placeholders: names them at the field.
     *
     * @param FormInterface<mixed> $form
     */
    private function placeholdersAreFine(FormInterface $form, MailFrame $frame): bool
    {
        $fine = true;
        foreach (['head' => $frame->head, 'foot' => $frame->foot] as $field => $text) {
            foreach (MailHtml::placeholderProblems($text, []) as $problem) {
                $fine = false;
                $form->get($field)->addError(new FormError($this->translator->trans('mail.template.unknown_placeholder', ['%name%' => $problem], 'core')));
            }
        }

        return $fine;
    }

    #[Route('/system/mail/frame/logo/remove', name: 'core_mail_frame_logo_remove', methods: ['POST'])]
    public function removeLogo(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('mail-frame-logo-remove', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->frames->removeLogo();
        $this->addFlash('success', $this->translator->trans('mail.frame.logo_removed', [], 'core'));

        return $this->redirectToRoute('core_mail_frame', [], Response::HTTP_SEE_OTHER);
    }
}
