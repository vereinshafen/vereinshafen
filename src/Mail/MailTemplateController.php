<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Module\ModuleSet;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

#[IsGranted('core.mail.manage')]
final class MailTemplateController extends AbstractController
{
    public function __construct(
        private readonly MailTemplates $templates,
        private readonly ModuleSet $modules,
        private readonly TranslatorInterface $translator,
        private readonly MailService $mails,
        private readonly MailTester $tester,
        private readonly InputRules $rules,
    ) {
    }

    #[Route('/system/mail/templates', name: 'core_mail_template_index', methods: ['GET'])]
    public function index(): Response
    {
        $owners = [];
        foreach ($this->modules->loaded() as $id => $manifest) {
            $owners[$id] = $manifest->name();
        }

        return $this->render('mail/templates.html.twig', ['templates' => $this->templates->all(), 'owners' => $owners]);
    }

    #[Route('/system/mail/templates/{key}', name: 'core_mail_template_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $key): Response
    {
        $template = $this->find($key);
        $user = $this->getUser();
        $form = $this->createForm(MailTemplateType::class, ['subject' => $template->subject, 'body' => $template->body, 'recipient' => $user instanceof Admin ? $user->getEmail() : ''], [
            'placeholders' => array_combine($texts = array_map(static fn(string $name): string => '{{' . $name . '}}', $template->placeholders), $texts),
        ]);
        $form->handleRequest($request);
        $preview = null;
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{subject: string, body: string, recipient: string} $data */
            $data = $form->getData();
            $action = (string) $request->request->get('action');
            if ($action === 'preview' || $action === 'test') {
                if ($this->placeholdersAreFine($form, $data, $template)) {
                    if ($action === 'preview') {
                        $preview = $this->mails->preview($data['subject'], $data['body']);
                    } else {
                        $this->sendTest($form, $data);
                    }
                }
            } else {
                try {
                    $this->templates->edit($key, $data['subject'], $data['body']);
                    $this->addFlash('success', $this->translator->trans('mail.template.saved', [], 'core'));

                    return $this->redirectToRoute('core_mail_template_edit', ['key' => $key], Response::HTTP_SEE_OTHER);
                } catch (InputRefusedException $refusal) {
                    $this->rules->onto($form, $refusal);
                } catch (UnknownPlaceholderException $e) {
                    foreach ($e->names as $name) {
                        $fields = array_filter(['subject', 'body'], static fn(string $field): bool => str_contains($data[$field], '{{' . $name . '}}'));
                        foreach ($fields === [] ? ['subject'] : $fields as $field) {
                            $form->get($field)->addError(new FormError($this->translator->trans('mail.template.unknown_placeholder', ['%name%' => $name], 'core')));
                        }
                    }
                }
            }
        }
        $status = $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('mail/template.html.twig', ['form' => $form, 'template' => $template, 'preview' => $preview], new Response(null, $status));
    }

    /**
     * Names unknown and broken placeholders at the field.
     *
     * @param FormInterface<mixed>                                    $form
     * @param array{subject: string, body: string, recipient: string} $data
     */
    private function placeholdersAreFine(FormInterface $form, array $data, MailTemplate $template): bool
    {
        $fine = true;
        foreach (['subject', 'body'] as $field) {
            foreach (MailHtml::placeholderProblems($data[$field], $template->placeholders) as $problem) {
                $fine = false;
                $form->get($field)->addError(new FormError($this->translator->trans('mail.template.unknown_placeholder', ['%name%' => $problem], 'core')));
            }
        }

        return $fine;
    }

    /**
     * @param FormInterface<mixed>                                    $form
     * @param array{subject: string, body: string, recipient: string} $data
     */
    private function sendTest(FormInterface $form, array $data): void
    {
        try {
            $to = new MailAddress($data['recipient']);
        } catch (InvalidMailAddressException) {
            $form->get('recipient')->addError(new FormError($this->translator->trans('mail.settings.recipient_invalid', [], 'core')));

            return;
        }
        $outcome = $this->tester->send($to, $data['subject'], $data['body']);
        $this->addFlash($outcome->type, $outcome->message);
    }

    #[Route('/system/mail/templates/{key}/reset', name: 'core_mail_template_reset', methods: ['POST'])]
    public function reset(Request $request, string $key): Response
    {
        $this->find($key);
        if (!$this->isCsrfTokenValid('mail-template-reset-' . $key, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->templates->reset($key);
        $this->addFlash('success', $this->translator->trans('mail.template.reset_done', [], 'core'));

        return $this->redirectToRoute('core_mail_template_edit', ['key' => $key], Response::HTTP_SEE_OTHER);
    }

    private function find(string $key): MailTemplate
    {
        try {
            return $this->templates->get($key);
        } catch (MailTemplateNotFoundException) {
            throw $this->createNotFoundException();
        }
    }
}
