<?php

namespace Vereinshafen\Access\Controller;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Form\RoleType;
use Vereinshafen\Access\Repository\RoleGrantRepository;

#[IsGranted('app.users')]
final class RoleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RoleGrantRepository $grants
    ) {
    }

    #[Route('/settings/roles', name: 'roles', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $role = new Role('');
        $form = $this->createForm(RoleType::class, $role)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($role);
            $this->entityManager->flush();
            $this->addFlash('success', new TranslatableMessage('role.created', ['%name%' => $role->getName()]));

            return $this->redirectToRoute('roles_show', ['id' => $role->getId()]);
        }

        return $this->render('access/roles.html.twig', [
            'roles' => $this->entityManager->getRepository(Role::class)->findBy([], ['name' => 'ASC']),
            'form' => $form
        ]);
    }

    #[Route('/settings/roles/{id}', name: 'roles_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $role = $this->load($id);
        $form = $this->createForm(RoleType::class, $role)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'role.saved');

            return $this->redirectToRoute('roles_show', ['id' => $id]);
        }
        if ($form->isSubmitted()) {
            $this->entityManager->refresh($role);
        }

        return $this->render('access/role.html.twig', [
            'role' => $role,
            'form' => $form,
            'holders' => $this->grants->holderCount($role)
        ]);
    }

    #[Route('/settings/roles/{id}/delete', name: 'roles_delete', requirements: ['id' => '\d+'], methods: 'POST')]
    public function delete(int $id, Request $request): RedirectResponse
    {
        $role = $this->load($id);
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'user.form_refused');

            return $this->redirectToRoute('roles_show', ['id' => $id]);
        }
        $this->entityManager->remove($role);
        try {
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('danger', new TranslatableMessage('role.delete.referred', ['%name%' => $role->getName()]));

            return $this->redirectToRoute('roles_show', ['id' => $id]);
        }
        $this->addFlash('success', new TranslatableMessage('role.deleted', ['%name%' => $role->getName()]));

        return $this->redirectToRoute('roles');
    }

    private function load(int $id): Role
    {
        return $this->entityManager->find(Role::class, $id) ?? throw $this->createNotFoundException();
    }
}
