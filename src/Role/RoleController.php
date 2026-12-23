<?php

namespace Vereinshafen\Core\Role;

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
final class RoleController extends AbstractController
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly RoleRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/roles', name: 'core_role_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('role/index.html.twig');
    }

    #[Route('/system/roles/new', name: 'core_role_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(RoleType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, array $rights, bool $all, array $ids, bool $required) => $this->roles->create($name, $rights, $all, $ids, $required))) {
            return $this->saved();
        }

        return $this->renderForm($form, null);
    }

    #[Route('/system/roles/{id}', name: 'core_role_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $role = $this->repository->find($id) ?? throw $this->createNotFoundException();
        $form = $this->createForm(RoleType::class, [
            'name' => $role->getName(),
            'rights' => $role->rightKeys(),
            'grants_all' => $role->grantsAll(),
            'second_factor_required' => $role->isSecondFactorRequired(),
            'grantable' => array_map(static fn(Role $grantable): ?int => $grantable->getId(), $role->grantableRoles()),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, array $rights, bool $all, array $ids, bool $required) => $this->roles->update($role, $name, $rights, $all, $ids, $required))) {
            return $this->saved();
        }

        return $this->renderForm($form, $role);
    }

    #[Route('/system/roles/{id}/delete', name: 'core_role_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('role-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $role = $this->repository->find($id) ?? throw $this->createNotFoundException();
        $this->roles->delete($role);
        $this->addFlash('success', $this->translator->trans('role.deleted', [], 'core'));

        return $this->redirectToRoute('core_role_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Runs the change with the submitted data; a refused name stands at the field.
     *
     * @param FormInterface<mixed>                                         $form
     * @param callable(string, list<string>, bool, list<int>, bool): mixed $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        /** @var array{name: string, rights: list<string>, grants_all: bool, second_factor_required: bool, grantable: list<int>} $data */
        $data = $form->getData();
        try {
            $change($data['name'], $data['rights'], (bool) $data['grants_all'], $data['grantable'], (bool) $data['second_factor_required']);
        } catch (InvalidNameException $e) {
            $form->get('name')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('role.saved', [], 'core'));

        return $this->redirectToRoute('core_role_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Role $role): Response
    {
        return $this->render('role/form.html.twig', ['form' => $form, 'role' => $role, 'holders' => $role === null ? 0 : $this->roles->holderCount($role)], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
