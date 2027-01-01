<?php

namespace Vereinshafen\Mail\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Form\TestMailType;
use Vereinshafen\Mail\Mailer;

#[IsGranted('app.settings')]
final class MailController extends AbstractController
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly TranslatorInterface $translator
    ) {
    }

    #[Route('/settings/mail/test', name: 'mail_test', methods: 'POST')]
    public function test(Request $request): RedirectResponse
    {
        $form = $this->createForm(TestMailType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $result = $this->mailer->send(
                $form->get('recipient')->getData(),
                $this->translator->trans('mail.test.subject'),
                $this->translator->trans('mail.test.text')
            );
            $this->addFlash($result->sent ? 'success' : 'danger', $result->message);
        } else {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('danger', $error->getMessage());
            }
        }

        return $this->redirectToRoute('settings');
    }
}
