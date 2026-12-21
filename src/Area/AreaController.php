<?php

namespace Vereinshafen\Core\Area;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Validation\InvalidNameException;

#[IsGranted('core.roles.manage')]
final class AreaController extends AbstractController
{
    public function __construct(
        private readonly AreaService $areas,
        private readonly AreaRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/areas', name: 'core_area_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('area/index.html.twig');
    }

    #[Route('/system/areas/new', name: 'core_area_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(AreaType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name) => $this->areas->create($name))) {
            return $this->saved();
        }

        return $this->renderForm($form, null);
    }

    #[Route('/system/areas/{id}', name: 'core_area_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $area = $this->find($id);
        $form = $this->createForm(AreaType::class, ['name' => $area->getName()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name) => $this->areas->rename($area, $name))) {
            return $this->saved();
        }

        return $this->renderForm($form, $area);
    }

    #[Route('/system/areas/{id}/archive', name: 'core_area_archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function archive(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('area-archive-' . $id, $request);
        $this->areas->archive($this->find($id));
        $this->addFlash('success', $this->translator->trans('area.archived', [], 'core'));

        return $this->redirectToRoute('core_area_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/areas/{id}/restore', name: 'core_area_restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('area-restore-' . $id, $request);
        $this->areas->restore($this->find($id));
        $this->addFlash('success', $this->translator->trans('area.restored', [], 'core'));

        return $this->redirectToRoute('core_area_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Area
    {
        try {
            return $this->repository->get($id);
        } catch (AreaNotFoundException) {
            throw $this->createNotFoundException();
        }
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * Runs the change with the submitted name; a refused name stands at the field.
     *
     * @param FormInterface<mixed>    $form
     * @param callable(string): mixed $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        /** @var array{name: string} $data */
        $data = $form->getData();
        try {
            $change($data['name']);
        } catch (InvalidNameException $e) {
            $form->get('name')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('area.saved', [], 'core'));

        return $this->redirectToRoute('core_area_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Area $area): Response
    {
        return $this->render('area/form.html.twig', ['form' => $form, 'area' => $area], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
