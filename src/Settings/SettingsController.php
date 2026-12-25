<?php

namespace Vereinshafen\Core\Settings;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The system settings page: the cards of the modules whose right the principal holds. */
final class SettingsController extends AbstractController
{
    /** @param iterable<SettingsContributorInterface> $cards */
    public function __construct(
        #[AutowireIterator('vereinshafen.settings')]
        private readonly iterable $cards,
        private readonly TranslatorInterface $translator,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/system/settings', name: 'core_settings', methods: ['GET', 'POST'], options: ['login_only' => true])]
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
            $key = (string) $request->request->get('_card');
            foreach ($cards as $card) {
                if ($card->key() !== $key) {
                    continue;
                }
                if (!$this->csrf->isTokenValid(new CsrfToken(self::tokenId($card), (string) $request->request->get('_token')))) {
                    throw $this->createAccessDeniedException('Invalid CSRF token.');
                }
                if ($card->handle($request)) {
                    $this->addFlash('success', $this->translator->trans('settings.saved', [], 'core'));

                    return $this->redirectToRoute('core_settings', [], Response::HTTP_SEE_OTHER);
                }

                return $this->renderCards($cards);
            }
            throw $this->createAccessDeniedException();
        }

        return $this->renderCards($cards);
    }

    /** @param list<SettingsContributorInterface> $cards */
    private function renderCards(array $cards): Response
    {
        $views = array_map(fn(SettingsContributorInterface $card): array => [
            'key' => $card->key(),
            'token' => $this->csrf->getToken(self::tokenId($card))->getValue(),
            'html' => $card->render(),
        ], $cards);

        return $this->render('settings/index.html.twig', ['cards' => $views]);
    }

    private static function tokenId(SettingsContributorInterface $card): string
    {
        return 'settings-' . $card->key();
    }
}
