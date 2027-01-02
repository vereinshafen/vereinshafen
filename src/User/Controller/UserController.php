<?php

namespace Vereinshafen\User\Controller;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Access\Form\RoleGrantType;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\Access\UserAreas;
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
    public function show(int $id, Request $request, UserAreas $userAreas): Response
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
        $grantForm = $this->createForm(RoleGrantType::class, null, [
            'user' => $user,
            'areas' => $userAreas->active('app.users')
        ])->handleRequest($request);
        $newGrant = $grantForm->getData();
        if ($newGrant !== null && $grantForm->isSubmitted() && $grantForm->isValid()) {
            $this->entityManager->persist($newGrant);
            $this->entityManager->flush();
            $this->addFlash('success', 'user.grant.added');

            return $this->redirectToRoute('users_show', ['id' => $id]);
        }

        return $this->render('user/show.html.twig', [
            'user' => $user,
            'form' => $form,
            'grantForm' => $grantForm,
            'grants' => $this->grants->grantsOf($user)
        ]);
    }

    #[Route(
        '/users/{id}/grants/{grant}/delete',
        name: 'users_grants_delete',
        requirements: ['id' => '\d+', 'grant' => '\d+'],
        methods: 'POST'
    )]
    public function deleteGrant(int $id, int $grant, Request $request): RedirectResponse
    {
        $user = $this->load($id);
        $roleGrant = $this->grants->findOneBy(['id' => $grant, 'user' => $user])
            ?? throw $this->createNotFoundException();
        if ($this->tokenIsValid($request)) {
            $this->entityManager->remove($roleGrant);
            $this->entityManager->flush();
            $this->addFlash('success', 'user.grant.removed');
        }

        return $this->redirectToRoute('users_show', ['id' => $id]);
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
        try {
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            $message = new TranslatableMessage('user.delete.referred', ['%email%' => $user->getEmail()]);
            $this->addFlash('danger', $message);

            return $this->redirectToRoute('users_show', ['id' => $id]);
        }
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
