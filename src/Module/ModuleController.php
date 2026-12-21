<?php

namespace Vereinshafen\Core\Module;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Kernel;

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
    ) {
    }

    #[Route('/system/modules', name: 'core_module_index', methods: ['GET'])]
    public function index(): Response
    {
        $this->intake->look();

        return $this->render('module/index.html.twig', [
            'modules' => $this->modules->all(),
            'safe_mode' => $this->kernel->isSafeMode(),
        ]);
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

        try {
            $status = $on ? $this->modules->enable($id) : $this->modules->disable($id);
        } catch (ModuleNotFoundException) {
            throw $this->createNotFoundException();
        } catch (CoreModuleSwitchException $e) {
            $this->addFlash('danger', $this->translator->trans('module.always_on', ['%name%' => $e->name], 'core'));

            return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
        } catch (ModuleDependencyException $e) {
            $this->addFlash('danger', $e->takeOverFirst
                ? $this->translator->trans('module.take_over_first', ['%name%' => $this->nameOf($id), '%names%' => implode(', ', $e->names)], 'core')
                : $this->translator->trans($on ? 'module.switch_first' : 'module.switch_off_first', ['%names%' => implode(', ', $e->names)], 'core'));

            return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
        }

        // Only a module that now runs (or waits for another one) is a success of switching on; one that is still running is a failure of switching off.
        $running = $status->condition === ModuleCondition::On || $status->condition === ModuleCondition::Paused;
        $success = $running === $on;
        $this->addFlash($success ? 'success' : 'danger', $this->translator->trans(
            $success ? ($on ? 'module.switched_on' : 'module.switched_off') : ($on ? 'module.switch_failed' : 'module.switch_off_failed'),
            ['%name%' => $status->name],
            'core',
        ));

        return $this->redirectToRoute('core_module_index', [], Response::HTTP_SEE_OTHER);
    }
}
