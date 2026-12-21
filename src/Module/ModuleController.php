<?php

namespace Vereinshafen\Core\Module;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepStatus;

/**
 * The module page. A module switched by a request is not in the kernel of that request, so switching answers
 * with a redirect. The time limit of the request is renewed by every child process (see ModuleProcess).
 */
#[IsGranted('core.modules.manage')]
final class ModuleController extends AbstractController
{
    private const string ID = '[a-z][a-z0-9_]*';

    public function __construct(
        private readonly ModuleManager $modules,
        private readonly ModuleIntake $intake,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly Connection $connection,
        private readonly ModuleRunReplay $replay,
        private readonly ModuleUpload $upload,
    ) {
    }

    #[Route('/system/modules', name: 'core_module_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page($this->createForm(ModuleUploadType::class));
    }

    #[Route('/system/modules/upload', name: 'core_module_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $form = $this->createForm(ModuleUploadType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('module')->getData();
            assert($file instanceof UploadedFile);
            try {
                $result = $this->upload->upload($file->getPathname());
                $this->addFlash('success', $this->translator->trans($result->replaced ? 'module.replaced' : 'module.uploaded', ['%name%' => $result->name], 'core'));

                return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
            } catch (ModuleUploadRefusedException $e) {
                $form->get('module')->addError(new FormError($this->translator->trans($e->reason, $e->parameters, 'core')));
            }
        }

        return $this->page($form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/system/modules/{id}/uninstall', name: 'core_module_uninstall', requirements: ['id' => self::ID], methods: ['GET', 'POST'])]
    public function uninstall(string $id, Request $request): Response
    {
        $post = $request->isMethod('POST');
        if ($post && !$this->isCsrfTokenValid('module-uninstall-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            if ($post) {
                $this->modules->uninstall($id);
                $this->addFlash('success', $this->translator->trans('module.uninstalled', ['%name%' => $this->nameOf($id)], 'core'));
            } else {
                return $this->render('module/uninstall.html.twig', ['preview' => $this->modules->uninstallPreview($id)]);
            }
        } catch (ModuleNotFoundException) {
            throw $this->createNotFoundException();
        } catch (CoreModuleSwitchException $e) {
            $this->addFlash('danger', $this->translator->trans('module.always_on', ['%name%' => $e->name], 'core'));
        } catch (ModuleRunningException $e) {
            $this->addFlash('danger', $this->translator->trans('module.uninstall_running', ['%name%' => $e->name], 'core'));
        } catch (ModuleDependencyException $e) {
            $this->addFlash('danger', $this->translator->trans('module.uninstall_needed', ['%names%' => implode(', ', $e->names)], 'core'));
        }

        return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function page(FormInterface $form, int $status = Response::HTTP_OK): Response
    {
        $this->intake->look();
        $switch = $this->switching();
        $url = '';
        if ($switch !== null) {
            $token = $this->stepRun($switch['id'])->data()['token'] ?? null;
            if (is_string($token) && $this->replay->tokens()->due($token)) {
                $url = '/system/modules/run/' . $token;
            }
        }

        return $this->render('module/index.html.twig', [
            'modules' => $this->modules->all(),
            'safe_mode' => $this->kernel->isSafeMode(),
            'switching' => $switch !== null,
            'run_url' => $url,
            'upload_form' => $form,
        ], new Response(null, $status));
    }

    /** Where no process can be started: the page advances the switch, one request after the other. */
    #[Route('/system/modules/advance', name: 'core_module_advance', methods: ['POST'])]
    public function advance(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('module-advance', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $switch = $this->switching();
        if ($switch !== null) {
            $steps = new ModuleSwitchRun($this->modules, $this->replay, $switch['id'], $switch['on'], $request->request->get('ended') === '1');
            $progress = $this->stepRun($switch['id'])->advance($steps);
            if ($progress->status === StepStatus::Done) {
                $this->finish($switch['id']);
                try {
                    $status = $steps->status();
                    if ($status !== null) {
                        $this->reportStatus($status, $switch['on']);
                    }
                } catch (Throwable $e) {
                    $this->reportRefusal($e, $switch['id'], $switch['on']);
                }
            } elseif ($progress->status === StepStatus::Failed) {
                $this->finish($switch['id']);
                $this->addFlash('danger', $this->translator->trans($switch['on'] ? 'module.switch_failed' : 'module.switch_off_failed', ['%name%' => $this->nameOf($switch['id'])], 'core'));
            }
        }

        return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/modules/{id}/enable', name: 'core_module_enable', requirements: ['id' => self::ID], methods: ['POST'])]
    public function enable(string $id, Request $request): Response
    {
        return $this->switch($id, $request, true);
    }

    #[Route('/system/modules/{id}/disable', name: 'core_module_disable', requirements: ['id' => self::ID], methods: ['POST'])]
    public function disable(string $id, Request $request): Response
    {
        return $this->switch($id, $request, false);
    }

    private function nameOf(string $id): string
    {
        foreach ($this->modules->all() as $status) {
            if ($status->id === $id) {
                return $status->name;
            }
        }

        return $id;
    }

    private function switch(string $id, Request $request, bool $on): Response
    {
        if (!$this->isCsrfTokenValid('module-switch-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!function_exists('proc_open')) {
            if ($this->switching() === null) {
                $this->stepRun($id)->reset();
                (new Filesystem())->dumpFile($this->marker(), json_encode(['id' => $id, 'on' => $on], JSON_THROW_ON_ERROR));
            }

            return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->reportStatus($on ? $this->modules->enable($id) : $this->modules->disable($id), $on);
        } catch (ModuleNotFoundException|CoreModuleSwitchException|ModuleDependencyException $e) {
            $this->reportRefusal($e, $id, $on);
        }

        return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
    }

    private function reportRefusal(Throwable $e, string $id, bool $on): void
    {
        if ($e instanceof ModuleNotFoundException) {
            throw $this->createNotFoundException();
        }
        if ($e instanceof CoreModuleSwitchException) {
            $this->addFlash('danger', $this->translator->trans('module.always_on', ['%name%' => $e->name], 'core'));
        } elseif ($e instanceof ModuleDependencyException) {
            $this->addFlash('danger', $this->translator->trans($on ? 'module.switch_first' : 'module.switch_off_first', ['%names%' => implode(', ', $e->names)], 'core'));
        } else {
            $this->addFlash('danger', $this->translator->trans($on ? 'module.switch_failed' : 'module.switch_off_failed', ['%name%' => $this->nameOf($id)], 'core'));
        }
    }

    private function reportStatus(ModuleStatus $status, bool $on): void
    {
        // Only a module that now runs (or waits for another one) is a success of switching on; one that is still running is a failure of switching off.
        $running = $status->condition === ModuleCondition::On || $status->condition === ModuleCondition::Paused;
        $success = $running === $on;
        $this->addFlash($success ? 'success' : 'danger', $this->translator->trans(
            $success ? ($on ? 'module.switched_on' : 'module.switched_off') : ($on ? 'module.switch_failed' : 'module.switch_off_failed'),
            ['%name%' => $status->name],
            'core',
        ));
    }

    private function stepRun(string $id): StepRun
    {
        return new StepRun('module-' . $id, $this->kernel->dataDir() . '/run', new LockFactory(new DoctrineDbalStore($this->connection, ['db_table' => 'core__lock'])));
    }

    private function marker(): string
    {
        return $this->kernel->dataDir() . '/run/module-switch-marker.json';
    }

    /** @return array{id: string, on: bool}|null the switch the page advances */
    private function switching(): ?array
    {
        $data = json_decode((string) @file_get_contents($this->marker()), true);

        return is_array($data) && is_string($data['id'] ?? null) && preg_match('/^' . self::ID . '$/', $data['id']) === 1 ? ['id' => $data['id'], 'on' => ($data['on'] ?? false) === true] : null;
    }

    private function finish(string $id): void
    {
        @unlink($this->marker());
        $this->stepRun($id)->reset();
    }
}
