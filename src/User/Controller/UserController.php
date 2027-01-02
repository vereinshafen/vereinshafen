<?php

namespace Vereinshafen\User\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Access\Form\UserRolesType;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Form\UserType;
use Vereinshafen\User\PasswordMailer;
use Vereinshafen\User\Repository\UserRepository;

#[IsGranted('app.users')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleGrantRepository $grants,
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    #[Route('/users', name: 'users', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $user = new User('', false);
        $form = $this->createForm(UserType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $this->addFlash('success', new TranslatableMessage('user.created', ['%email%' => $user->getEmail()]));

            return $this->redirectToRoute('users_show', ['id' => $user->getId()]);
        }

        return $this->render('user/index.html.twig', [
            'users' => $this->users->findBy([], ['administrator' => 'DESC', 'email' => 'ASC']),
            'form' => $form
        ]);
    }

    #[Route('/users/{id}', name: 'users_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $user = $this->load($id);
        $form = $this->createForm(UserType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'user.saved');

            return $this->redirectToRoute('users_show', ['id' => $id]);
        }
        if ($form->isSubmitted()) {
            $this->entityManager->refresh($user);
        }
        $rolesForm = $this->createForm(UserRolesType::class, ['roles' => $this->grants->rolesOf($user)])
            ->handleRequest($request);
        if ($rolesForm->isSubmitted() && $rolesForm->isValid()) {
            $this->grants->replace($user, $rolesForm->get('roles')->getData());
            $this->addFlash('success', 'user.roles.saved');

            return $this->redirectToRoute('users_show', ['id' => $id]);
        }

        return $this->render('user/show.html.twig', ['user' => $user, 'form' => $form, 'rolesForm' => $rolesForm]);
    }

    #[Route('/users/{id}/invitation', name: 'users_invitation', requirements: ['id' => '\d+'], methods: 'POST')]
    public function invite(int $id, Request $request, PasswordMailer $passwordMailer): RedirectResponse
    {
        $user = $this->load($id);
        if ($this->tokenIsValid($request)) {
            $result = $passwordMailer->sendInvitation($user);
            $this->addFlash($result->sent ? 'success' : 'danger', $result->message);
        }

        return $this->redirectToRoute('users_show', ['id' => $id]);
    }

    #[Route('/users/{id}/lock', name: 'users_lock', requirements: ['id' => '\d+'], methods: 'POST')]
    public function lock(int $id, Request $request): RedirectResponse
    {
        return $this->setLocked($id, $request, true);
    }

    #[Route('/users/{id}/unlock', name: 'users_unlock', requirements: ['id' => '\d+'], methods: 'POST')]
    public function unlock(int $id, Request $request): RedirectResponse
    {
        return $this->setLocked($id, $request, false);
    }

    #[Route('/users/{id}/delete', name: 'users_delete', requirements: ['id' => '\d+'], methods: 'POST')]
    public function delete(int $id, Request $request): RedirectResponse
    {
        $user = $this->load($id);
        if (!$this->tokenIsValid($request)) {
            return $this->redirectToRoute('users_show', ['id' => $id]);
        }
        $this->entityManager->remove($user);
        $this->entityManager->flush();
        $this->addFlash('success', new TranslatableMessage('user.deleted', ['%email%' => $user->getEmail()]));

        return $this->redirectToRoute('users');
    }

    private function setLocked(int $id, Request $request, bool $locked): RedirectResponse
    {
        $user = $this->load($id);
        if ($this->tokenIsValid($request)) {
            $user->setLocked($locked);
            $this->entityManager->flush();
            $this->addFlash('success', new TranslatableMessage($locked ? 'user.lock.done' : 'user.unlock.done', [
                '%email%' => $user->getEmail()
            ]));
        }

        return $this->redirectToRoute('users_show', ['id' => $id]);
    }

    /** Checks the token of an action without input; a refused one is told at the page. */
    private function tokenIsValid(Request $request): bool
    {
        $valid = $this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'));
        if (!$valid) {
            $this->addFlash('danger', 'user.form_refused');
        }

        return $valid;
    }

    /** The administrator has no page and nothing is done to it here. */
    private function load(int $id): User
    {
        $user = $this->users->find($id) ?? throw $this->createNotFoundException();
        if ($user->isAdministrator()) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
