<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SelfServiceController extends AbstractController
{
    public function __construct(private readonly SelfServiceAccess $access)
    {
    }

    #[Route('/me', name: 'members_me', methods: ['GET'])]
    public function me(): Response
    {
        $this->access->memberId() ?? throw $this->createNotFoundException();

        return $this->render('@Members/self_service/me.html.twig');
    }
}
