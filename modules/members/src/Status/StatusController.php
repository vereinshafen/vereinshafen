<?php

namespace Vereinshafen\Members\Status;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

final class StatusController extends AbstractController
{
    public function __construct(
        private readonly StatusService $statuses,
        private readonly StatusRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/statuses', name: 'members_status_index', methods: ['GET'])]
    #[IsGranted(MembersModule::WRITE)]
    public function index(): Response
    {
        return $this->render('@Members/status/index.html.twig');
    }

    #[Route('/statuses/new', name: 'members_status_new', methods: ['GET', 'POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function new(Request $request): Response
    {
        $form = $this->createForm(StatusType::class, ['name' => '', 'position' => $this->repository->nextPosition()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, int $position) => $this->statuses->create($name, $position))) {
            return $this->saved();
        }

        return $this->renderForm($form, null);
    }

    #[Route('/statuses/{id}', name: 'members_status_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function edit(int $id, Request $request): Response
    {
        $status = $this->find($id);
        $form = $this->createForm(StatusType::class, ['name' => $status->getName(), 'position' => $status->getPosition()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, int $position) => $this->statuses->update($status, $name, $position))) {
            return $this->saved();
        }

        return $this->renderForm($form, $status);
    }

    #[Route('/statuses/{id}/delete', name: 'members_status_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('status-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $status = $this->find($id);
        try {
            $this->statuses->delete($status);
        } catch (InUseException $e) {
            $form = $this->createForm(StatusType::class, ['name' => $status->getName(), 'position' => $status->getPosition()]);
            $this->addFlash('danger', $this->translator->trans('status.in_use', ['%count%' => $e->members], 'members'));

            return $this->renderForm($form, $status, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->addFlash('success', $this->translator->trans('status.deleted', [], 'members'));

        return $this->redirectToRoute('members_status_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Status
    {
        return $this->repository->find($id) ?? throw $this->createNotFoundException();
    }

    /**
     * Runs the change with the submitted values; a refused name stands at the field.
     *
     * @param FormInterface<mixed>         $form
     * @param callable(string, int): mixed $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        /** @var array{name: string, position: int} $data */
        $data = $form->getData();
        try {
            $change($data['name'], $data['position']);
        } catch (InvalidNameException $e) {
            $form->get('name')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('status.saved', [], 'members'));

        return $this->redirectToRoute('members_status_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Status $status, ?int $code = null): Response
    {
        $code ??= $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('@Members/status/form.html.twig', ['form' => $form, 'status' => $status], new Response(null, $code));
    }
}
