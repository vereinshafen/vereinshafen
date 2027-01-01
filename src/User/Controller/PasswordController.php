<?php

namespace Vereinshafen\User\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Form\ChangePasswordType;
use Vereinshafen\User\Form\ForgottenPasswordType;
use Vereinshafen\User\Form\NewPasswordType;
use Vereinshafen\User\PasswordLink;
use Vereinshafen\User\Repository\UserRepository;

final class PasswordController extends AbstractController
{
    #[Route('/password/forgotten', name: 'password_forgotten', methods: ['GET', 'POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function forgotten(
        Request $request,
        UserRepository $users,
        PasswordLink $passwordLink,
        Mailer $mailer,
        Environment $twig,
        TranslatorInterface $translator,
        RateLimiterFactoryInterface $passwordLinkLimiter
    ): Response {
        $form = $this->createForm(ForgottenPasswordType::class)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            if ($form->isSubmitted()) {
                $this->addFlash('danger', 'user.password.forgotten_refused');
            }

            return $this->render('user/password_forgotten.html.twig', ['form' => $form]);
        }

        $email = mb_strtolower($form->getData()['email']);
        $user = $users->loadUserByIdentifier($email);
        $accepted = $passwordLinkLimiter->create($email)->consume()->isAccepted();
        if ($accepted && $user !== null && !$user->isLocked()) {
            $link = $passwordLink->create($user, PasswordLink::FORGOTTEN_LIFETIME);
            $mailer->send(
                $email,
                $translator->trans('user.password.forgotten_subject'),
                $twig->render('user/forgotten_password.txt.twig', ['link' => $link])
            );
        }

        $this->addFlash('success', 'user.password.forgotten_sent');

        return $this->redirectToRoute('login');
    }

    #[Route('/password/new', name: 'password_new', methods: ['GET', 'POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function new(
        Request $request,
        PasswordLink $passwordLink,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $passwordLink->consume($request);
        if ($user === null) {
            return $this->render('user/password_new.html.twig', ['form' => null]);
        }

        $form = $this->createForm(NewPasswordType::class, null, ['action' => $request->getRequestUri()])
            ->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->getData()['password']));
            $entityManager->flush();
            $this->addFlash('success', 'user.password.saved');

            return new RedirectResponse($this->generateUrl('login'));
        }

        if ($form->isSubmitted()) {
            $this->addFlash('danger', 'user.password.new_refused');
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

        if ($form->isSubmitted()) {
            $this->addFlash('danger', 'user.password.change_refused');
        }

        return $this->render('user/password_change.html.twig', ['form' => $form]);
    }
}
