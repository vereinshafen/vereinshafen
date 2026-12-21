<?php

namespace Vereinshafen\Core\Settings;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The system settings page: the cards of the modules whose right the principal holds. */
final class SettingsController extends AbstractController
{
    /** @param iterable<SettingsContributorInterface> $cards */
    public function __construct(
        #[AutowireIterator('vereinshafen.settings')]
        private readonly iterable $cards,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/settings', name: 'core_settings', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $cards = [];
        foreach ($this->cards as $card) {
            if ($this->isGranted($card->right())) {
                $cards[] = $card;
            }
        }
        if ($cards === []) {
            throw $this->createAccessDeniedException();
        }

        if ($request->isMethod('POST')) {
            foreach ($cards as $card) {
                if ($card->handle($request)) {
                    $this->addFlash('success', $this->translator->trans('settings.saved', [], 'core'));

                    return $this->redirectToRoute('core_settings', [], Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('settings/index.html.twig', ['cards' => array_map(static fn(SettingsContributorInterface $card): string => $card->render(), $cards)]);
    }
}
