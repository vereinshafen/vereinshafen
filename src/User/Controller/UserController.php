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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Form\UserType;
use Vereinshafen\User\PasswordLink;
use Vereinshafen\User\Repository\UserRepository;

#[IsGranted('app.users')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $users,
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

            return $this->redirectToRoute('user', ['id' => $user->getId()]);
        }
        if ($form->isSubmitted()) {
            $this->addFlash('danger', 'user.refused');
        }
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('user/index.html.twig', [
            'users' => $this->users->findBy([], ['administrator' => 'DESC', 'email' => 'ASC']),
            'form' => $form
        ], new Response(status: $status));
    }

    #[Route('/users/{id}', name: 'user', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $user = $this->load($id, true);
        $form = $this->createForm(UserType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'user.saved');

            return $this->redirectToRoute('user', ['id' => $id]);
        }
        if ($form->isSubmitted()) {
            $this->addFlash('danger', 'user.refused');
        }
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('user/show.html.twig', ['user' => $user, 'form' => $form], new Response(status: $status));
    }

    #[Route('/users/{id}/invitation', name: 'user_invitation', requirements: ['id' => '\d+'], methods: 'POST')]
    public function invite(
        int $id,
        Request $request,
        PasswordLink $passwordLink,
        Mailer $mailer,
        Environment $twig,
        TranslatorInterface $translator
    ): RedirectResponse {
        $user = $this->load($id, false);
        if ($this->tokenIsValid($request)) {
            $link = $passwordLink->create($user, PasswordLink::INVITATION_LIFETIME);
            $result = $mailer->send(
                $user->getEmail(),
                $translator->trans('user.invitation.subject'),
                $twig->render('user/invitation.txt.twig', ['link' => $link])
            );
            $this->addFlash($result->sent ? 'success' : 'danger', $result->message);
        }

        return $this->redirectToRoute('user', ['id' => $id]);
    }

    #[Route('/users/{id}/lock', name: 'user_lock', requirements: ['id' => '\d+'], methods: 'POST')]
    public function lock(int $id, Request $request): RedirectResponse
    {
        return $this->setLocked($id, $request, true);
    }

    #[Route('/users/{id}/unlock', name: 'user_unlock', requirements: ['id' => '\d+'], methods: 'POST')]
    public function unlock(int $id, Request $request): RedirectResponse
    {
        return $this->setLocked($id, $request, false);
    }

    #[Route('/users/{id}/delete', name: 'user_delete', requirements: ['id' => '\d+'], methods: 'POST')]
    public function delete(int $id, Request $request): RedirectResponse
    {
        $user = $this->load($id, false);
        if (!$this->tokenIsValid($request)) {
            return $this->redirectToRoute('user', ['id' => $id]);
        }
        $this->entityManager->remove($user);
        $this->entityManager->flush();
        $this->addFlash('success', new TranslatableMessage('user.deleted', ['%email%' => $user->getEmail()]));

        return $this->redirectToRoute('users');
    }

    private function setLocked(int $id, Request $request, bool $locked): RedirectResponse
    {
        $user = $this->load($id, false);
        if ($this->tokenIsValid($request)) {
            $user->setLocked($locked);
            $this->entityManager->flush();
            $this->addFlash('success', new TranslatableMessage($locked ? 'user.lock.done' : 'user.unlock.done', [
                '%email%' => $user->getEmail()
            ]));
        }

        return $this->redirectToRoute('user', ['id' => $id]);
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

    /**
     * The administrator's page is open to the administrator only, and nothing else is done to the administrator.
     */
    private function load(int $id, bool $administratorMayOpen): User
    {
        $user = $this->users->find($id) ?? throw $this->createNotFoundException();
        $current = $this->getUser();
        $isAdministrator = $current instanceof User && $current->isAdministrator();
        if ($user->isAdministrator() && !($administratorMayOpen && $isAdministrator)) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
