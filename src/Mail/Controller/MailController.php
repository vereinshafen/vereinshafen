<?php

namespace Vereinshafen\Mail\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Form\MailSettingsType;
use Vereinshafen\Mail\Form\TestMailType;
use Vereinshafen\Mail\Mailer;

final class MailController extends AbstractController
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly FormFactoryInterface $formFactory,
        private readonly TranslatorInterface $translator
    ) {
    }

    #[Route('/mail', name: 'mail_settings', methods: 'GET')]
    public function show(): Response
    {
        return $this->page($this->settingsForm(), $this->testForm());
    }

    #[Route('/mail/settings', name: 'mail_settings_save', methods: 'POST')]
    public function save(Request $request): Response
    {
        $form = $this->settingsForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->mailer->saveSettings($form->getData());
            $this->addFlash('success', 'mail.settings.saved');

            return $this->redirectToRoute('mail_settings');
        }
        $this->addFlash('danger', 'mail.settings.refused');

        return $this->page($form, $this->testForm(), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/mail/test', name: 'mail_test', methods: 'POST')]
    public function test(Request $request): Response
    {
        $form = $this->testForm()->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($this->settingsForm(), $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $result = $this->mailer->send(
            $form->get('recipient')->getData(),
            $this->translator->trans('mail.test.subject'),
            $this->translator->trans('mail.test.text')
        );
        $this->addFlash($result->sent ? 'success' : 'danger', $result->message);

        return $this->redirectToRoute('mail_settings');
    }

    /**
     * @param FormInterface<mixed> $settingsForm
     * @param FormInterface<mixed> $testForm
     */
    private function page(FormInterface $settingsForm, FormInterface $testForm, int $status = 200): Response
    {
        return $this->render('mail/index.html.twig', [
            'settingsForm' => $settingsForm,
            'testForm' => $testForm
        ], new Response(status: $status));
    }

    /**
     * @return FormInterface<mixed>
     */
    private function settingsForm(): FormInterface
    {
        $options = ['action' => $this->generateUrl('mail_settings_save')];

        return $this->formFactory->create(MailSettingsType::class, $this->mailer->settings(), $options);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function testForm(): FormInterface
    {
        return $this->formFactory->create(TestMailType::class, null, ['action' => $this->generateUrl('mail_test')]);
    }
}
