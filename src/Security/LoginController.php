<?php

namespace Vereinshafen\Core\Security;

use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Vereinshafen\Core\Settings\Settings;

final class LoginController extends AbstractController
{
    public function __construct(private readonly Settings $settings)
    {
    }

    #[Route('/login', name: 'core_login', options: ['public' => true])]
    public function login(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        $error = $authenticationUtils->getLastAuthenticationError();
        $throttled = $error instanceof TooManyLoginAttemptsAuthenticationException;
        $minutes = $throttled ? ($error->getMessageData()['%minutes%'] ?? null) : null;

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $error !== null,
            'throttled' => $throttled,
            'minutes' => $minutes,
            'member_login' => $this->settings->get('login.member_login', false) === true,
            'logged_out' => $request->query->has('abgemeldet'),
        ]);
    }

    /** Handled by the firewall; the route only has to exist. */
    #[Route('/logout', name: 'core_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new LogicException('The firewall handles the logout.');
    }
}
