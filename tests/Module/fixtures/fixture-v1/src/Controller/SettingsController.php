<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SettingsController extends AbstractController
{
    #[Route('/settings/fixture', name: 'fixture_settings')]
    #[IsGranted('ROLE_USER')]
    public function settings(): Response
    {
        return $this->render('@FixtureModule/settings.html.twig');
    }
}
