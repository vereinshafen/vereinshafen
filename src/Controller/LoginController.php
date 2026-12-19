<?php

namespace Vereinshafen\Core\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LoginController extends AbstractController
{
    #[Route('/login', name: 'core_login', options: ['public' => true])]
    public function login(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => null !== $authenticationUtils->getLastAuthenticationError(),
            'logged_out' => $request->query->has('abgemeldet'),
        ]);
    }

    /** Handled by the firewall; the route only has to exist. */
    #[Route('/logout', name: 'core_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall handles the logout.');
    }
}
