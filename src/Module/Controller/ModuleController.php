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
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Module\EnabledModules;
use Vereinshafen\Module\Form\SwitchType;
use Vereinshafen\Module\Form\UploadType;
use Vereinshafen\Module\InstalledModule;
use Vereinshafen\Module\ModuleInstaller;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Module\RefusedArchive;

final class ModuleController extends AbstractController
{
    public function __construct(
        private readonly ModuleReader $reader,
        private readonly EnabledModules $enabledModules,
        private readonly ModuleInstaller $installer,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory
    ) {
    }

    #[Route('/modules', name: 'module_list', methods: 'GET')]
    public function list(): Response
    {
        return $this->page($this->uploadForm());
    }

    #[Route('/modules/upload', name: 'module_upload', methods: 'POST')]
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

    #[Route('/modules/{id}/switch-on', name: 'module_switch_on', methods: 'POST')]
    public function switchOn(string $id, Request $request): RedirectResponse
    {
        $module = $this->module($id);
        $form = $this->switchForm($module)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'module.form_refused');
        } elseif ($module->unfit !== null) {
            $this->addFlash('danger', $module->unfit);
        } else {
            $this->enabledModules->switchOn($id);
            $this->addFlash('success', 'module.switched_on');
        }

        return $this->redirectToRoute('module_list');
    }

    #[Route('/modules/{id}/switch-off', name: 'module_switch_off', methods: 'POST')]
    public function switchOff(string $id, Request $request): RedirectResponse
    {
        $form = $this->switchForm($this->module($id))->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'module.form_refused');
        } else {
            $this->enabledModules->switchOff($id);
            $this->addFlash('success', 'module.switched_off');
        }

        return $this->redirectToRoute('module_list');
    }

    /**
     * @param FormInterface<mixed> $uploadForm
     */
    private function page(FormInterface $uploadForm): Response
    {
        $switchForms = [];
        foreach ($this->reader->modules() as $module) {
            $switchForms[$module->id] = $this->switchForm($module)->createView();
        }

        return $this->render('module/index.html.twig', [
            'uploadForm' => $uploadForm,
            'modules' => $this->reader->modules(),
            'switchForms' => $switchForms,
            'skippedFolders' => $this->reader->skippedFolders()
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

    /**
     * The button that switches the module on or, when it is on, off.
     *
     * @return FormInterface<null>
     */
    private function switchForm(InstalledModule $module): FormInterface
    {
        $route = $module->enabled ? 'module_switch_off' : 'module_switch_on';

        return $this->formFactory->createNamed('switch_' . $module->id, SwitchType::class, null, [
            'action' => $this->generateUrl($route, ['id' => $module->id]),
            'on' => $module->enabled
        ]);
    }
}
