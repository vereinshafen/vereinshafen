<?php

namespace Vereinshafen\MassMail;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(MassMailModule::SEND)]
final class ComposeController extends AbstractController
{
    #[Route('/new', name: 'mass_mail_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('@MassMail/new.html.twig', ['draftId' => null]);
    }
}
