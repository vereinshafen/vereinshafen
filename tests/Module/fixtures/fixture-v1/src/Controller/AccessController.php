<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pages that name who may open them in every way a module can, and in ways that keep a page closed.
 */
final class AccessController
{
    #[Route('/fixture/public', name: 'fixture_public')]
    #[IsGranted('PUBLIC_ACCESS')]
    public function everybody(): Response
    {
        return new Response('Für alle');
    }

    #[Route('/fixture/user', name: 'fixture_user')]
    #[IsGranted('ROLE_USER')]
    public function everyUser(): Response
    {
        return new Response('Für jeden Benutzer');
    }

    #[Route('/fixture/nobody', name: 'fixture_nobody')]
    public function nobody(): Response
    {
        return new Response('Für niemanden');
    }

    #[Route('/fixture/two-rights', name: 'fixture_two_rights')]
    #[IsGranted('ROLE_USER')]
    #[IsGranted('app.settings')]
    public function twoRights(): Response
    {
        return new Response('Zwei Rechte');
    }

    #[Route('/fixture/unknown-right', name: 'fixture_unknown_right')]
    #[IsGranted('fixture.misspelt')]
    public function unknownRight(): Response
    {
        return new Response('Unbekanntes Recht');
    }
}
