<?php

namespace Vereinshafen\Core\Background;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The page that shows the address of background work. */
#[IsGranted('ROLE_ADMIN')]
final class BackgroundController extends AbstractController
{
    public function __construct(
        private readonly CronToken $token,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $appUrl,
    ) {
    }

    #[Route('/system/background', name: 'core_background', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('background/index.html.twig', [
            'address' => rtrim($this->appUrl, '/') . $this->generateUrl('core_cron', ['token' => $this->token->get()]),
        ]);
    }
}
