<?php

namespace Vereinshafen\User\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\LoginLink\Exception\InvalidLoginLinkExceptionInterface;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Form\ChangePasswordType;
use Vereinshafen\User\Form\ForgottenPasswordType;
use Vereinshafen\User\Form\NewPasswordType;
use Vereinshafen\User\PasswordMailer;
use Vereinshafen\User\Repository\UserRepository;

final class PasswordController extends AbstractController
{
    #[Route('/password/forgotten', name: 'password_forgotten', methods: ['GET', 'POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function forgotten(
        Request $request,
        UserRepository $users,
        PasswordMailer $passwordMailer,
        RateLimiterFactoryInterface $passwordLinkLimiter
    ): Response {
        $form = $this->createForm(ForgottenPasswordType::class)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('user/password_forgotten.html.twig', ['form' => $form]);
        }

        $email = mb_strtolower($form->getData()['email']);
        $user = $users->loadUserByIdentifier($email);
        $accepted = $passwordLinkLimiter->create($email)->consume()->isAccepted();
        if ($accepted && $user !== null && !$user->isLocked()) {
            $passwordMailer->sendForgotten($user);
        }

        $this->addFlash('success', 'user.password.forgotten_sent');

        return $this->redirectToRoute('login');
    }

    #[Route('/password/new', name: 'password_new', methods: ['GET', 'POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function new(
        Request $request,
        #[Autowire(service: 'app.password_link_handler')]
        LoginLinkHandlerInterface $handler,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager
    ): Response {
        try {
            $user = $handler->consumeLoginLink($request);
        } catch (InvalidLoginLinkExceptionInterface) {
            $user = null;
        }
        if (!$user instanceof User) {
            return $this->render('user/password_new.html.twig', ['form' => null]);
        }

        $form = $this->createForm(NewPasswordType::class, null, ['action' => $request->getRequestUri()])
            ->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->getData()['password']));
            $entityManager->flush();
            $this->addFlash('success', 'user.password.saved');

            return $this->redirectToRoute('login');
        }

        return $this->render('user/password_new.html.twig', ['form' => $form]);
    }

    #[Route('/password', name: 'password_change', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function change(
        Request $request,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        assert($user instanceof User);

        $form = $this->createForm(ChangePasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->getData()['password']));
            $entityManager->flush();
            $this->addFlash('success', 'user.password.saved_own');

            return $this->redirectToRoute('dashboard');
        }

        return $this->render('user/password_change.html.twig', ['form' => $form]);
    }
}
