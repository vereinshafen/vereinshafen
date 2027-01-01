<?php

namespace Vereinshafen\Fixture\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SettingsController extends AbstractController
{
    #[Route('/settings/fixture', name: 'fixture_settings')]
    public function settings(): Response
    {
        return $this->render('@FixtureModule/settings.html.twig');
    }
}
