<?php

namespace Vereinshafen\MassMail;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(MassMailModule::CONFIGURE)]
final class MailingSettingsController extends AbstractController
{
    public function __construct(private readonly MailingSettings $settings, private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/settings', name: 'mass_mail_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $form = $this->createForm(MailingSettingsType::class, ['keep_days' => $this->settings->keepDays()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{keep_days: int|null} $data */
            $data = $form->getData();
            $this->settings->saveKeepDays($data['keep_days']);
            $this->addFlash('success', $this->translator->trans('settings.saved', [], 'mass_mail'));

            return $this->redirectToRoute('mass_mail_settings', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('@MassMail/settings.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
