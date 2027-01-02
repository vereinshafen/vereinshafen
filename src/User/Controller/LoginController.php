<?php

namespace Vereinshafen\User\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Vereinshafen\User\Repository\UserRepository;

final class LoginController extends AbstractController
{
    #[Route('/login', name: 'login')]
    #[IsGranted('PUBLIC_ACCESS')]
    public function __invoke(AuthenticationUtils $authenticationUtils, UserRepository $users): Response
    {
        if ($users->count([]) === 0) {
            return $this->redirectToRoute('setup');
        }

        return $this->render('user/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError()
        ]);
    }
}
