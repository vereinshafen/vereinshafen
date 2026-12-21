<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Module\ModuleSet;

#[IsGranted('core.mail.manage')]
final class MailTemplateController extends AbstractController
{
    public function __construct(
        private readonly MailTemplates $templates,
        private readonly ModuleSet $modules,
        private readonly TranslatorInterface $translator,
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
        $form = $this->createForm(MailTemplateType::class, ['subject' => $template->subject, 'body' => $template->body]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{subject: string, body: string} $data */
            $data = $form->getData();
            try {
                $this->templates->edit($key, $data['subject'], $data['body']);
                $this->addFlash('success', $this->translator->trans('mail.template.saved', [], 'core'));

                return $this->redirectToRoute('core_mail_template_edit', ['key' => $key], Response::HTTP_SEE_OTHER);
            } catch (UnknownPlaceholderException $e) {
                foreach ($e->names as $name) {
                    $fields = array_filter(['subject', 'body'], static fn(string $field): bool => str_contains($data[$field], '{{' . $name . '}}'));
                    foreach ($fields === [] ? ['subject'] : $fields as $field) {
                        $form->get($field)->addError(new FormError($this->translator->trans('mail.template.unknown_placeholder', ['%name%' => $name], 'core')));
                    }
                }
            }
        }

        return $this->render('mail/template.html.twig', ['form' => $form, 'template' => $template], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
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
