<?php

namespace Vereinshafen\Mail\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Form\TestMailType;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Settings\Controller\SettingsController;

#[IsGranted('app.settings')]
final class MailController extends AbstractController
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly TranslatorInterface $translator
    ) {
    }

    #[Route('/settings/mail/test', name: 'mail_test', methods: 'POST')]
    public function test(Request $request): Response
    {
        $form = $this->createForm(TestMailType::class)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            // The settings page shows the form again with its errors, see TestMailSlot.
            // The page of the sub-request needs the nonce of the main request for its scripts.
            $nonce = ['csp_nonce' => $request->attributes->get('csp_nonce')];

            return $this->forward(SettingsController::class . '::settings', $nonce)
                ->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $result = $this->mailer->send(
            $form->get('recipient')->getData(),
            $this->translator->trans('mail.test.subject'),
            $this->translator->trans('mail.test.text')
        );
        $this->addFlash($result->sent ? 'success' : 'danger', $result->message);

        return $this->redirectToRoute('settings');
    }
}
