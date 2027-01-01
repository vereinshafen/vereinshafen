<?php

namespace Vereinshafen\Module\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Module\EnabledModulesFile;
use Vereinshafen\Module\Form\UploadType;
use Vereinshafen\Module\Model\InstalledModule;
use Vereinshafen\Module\ModuleInstaller;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Module\RefusedArchive;

#[IsGranted('app.settings')]
final class ModuleController extends AbstractController
{
    public function __construct(
        private readonly ModuleReader $reader,
        private readonly EnabledModulesFile $enabledModulesFile,
        private readonly ModuleInstaller $installer,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory
    ) {
    }

    #[Route('/settings/modules', name: 'module_list', methods: 'GET')]
    public function list(): Response
    {
        return $this->page($this->uploadForm());
    }

    #[Route('/settings/modules/upload', name: 'module_upload', methods: 'POST')]
    public function upload(Request $request): Response
    {
        $form = $this->uploadForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('archive')->getData();
            assert($file instanceof UploadedFile);
            try {
                $module = $this->installer->install($file->getPathname());
                $this->addFlash('success', new TranslatableMessage('module.upload.done', ['%id%' => $module->id]));

                return $this->redirectToRoute('module_list');
            } catch (RefusedArchive $refused) {
                $form->get('archive')->addError(new FormError($refused->reason->trans($this->translator)));
            }
        }
        $this->addFlash('danger', 'module.upload.refused');

        return $this->page($form);
    }

    #[Route('/settings/modules/{id}/enable', name: 'module_enable', methods: 'POST')]
    public function enable(string $id, Request $request): RedirectResponse
    {
        $module = $this->module($id);
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'module.form_refused');
        } elseif ($module->unfit !== null) {
            $this->addFlash('danger', $module->unfit);
        } else {
            $this->enabledModulesFile->enable($id);
            $this->addFlash('success', new TranslatableMessage('module.enabled', ['%id%' => $id]));
        }

        return $this->redirectToRoute('module_list');
    }

    #[Route('/settings/modules/{id}/disable', name: 'module_disable', methods: 'POST')]
    public function disable(string $id, Request $request): RedirectResponse
    {
        $this->module($id);
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'module.form_refused');
        } else {
            $this->enabledModulesFile->disable($id);
            $this->addFlash('success', new TranslatableMessage('module.disabled', ['%id%' => $id]));
        }

        return $this->redirectToRoute('module_list');
    }

    /**
     * @param FormInterface<mixed> $uploadForm
     */
    private function page(FormInterface $uploadForm): Response
    {
        return $this->render('module/index.html.twig', [
            'uploadForm' => $uploadForm,
            'modules' => $this->reader->modules()
        ]);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function uploadForm(): FormInterface
    {
        $action = $this->generateUrl('module_upload');

        return $this->formFactory->createNamed('upload', UploadType::class, null, ['action' => $action]);
    }

    private function module(string $id): InstalledModule
    {
        foreach ($this->reader->modules() as $module) {
            if ($module->id === $id) {
                return $module;
            }
        }

        throw $this->createNotFoundException();
    }
}
