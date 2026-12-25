<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\MailRecipientInterface;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Settings\Settings;

/**
 * The page "Zweiter Faktor" and the set-up of the authenticator app or of a security key, also the forced one after the
 * password (IAM-12, IAM-17, IAM-18, IAM-20). The codes, the secret and the challenge live in the session until the first factor is stored.
 */
final class SecondFactorController extends AbstractController
{
    private const string STATE_KEY = 'core.second_factor_setup';
    private const string CSRF_ID = 'second_factor_setup';

    public function __construct(
        private readonly SecondFactor $factors,
        private readonly SecurityKeys $securityKeys,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Settings $settings,
        private readonly TranslatorInterface $translator,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/system/second-factor', name: 'core_second_factor', methods: ['GET'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function index(): Response
    {
        return $this->page([]);
    }

    #[Route('/system/second-factor/remove', name: 'core_second_factor_remove', methods: ['POST'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function remove(Request $request): Response
    {
        $user = $this->principal();
        if (!$this->confirmed($request)) {
            return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
        }
        try {
            $this->factors->removeTotp($user);
            $this->addFlash('success', $this->translator->trans('second_factor.removed', [], 'core'));
        } catch (FactorRequiredException) {
            $this->addFlash('danger', $this->translator->trans('second_factor.remove_required', [], 'core'));
        }

        return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/second-factor/keys/{id}/remove', name: 'core_second_factor_key_remove', requirements: ['id' => '\d+'], methods: ['POST'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function removeKey(Request $request, int $id): Response
    {
        if ($this->confirmed($request)) {
            try {
                $this->factors->removeKey($this->principal(), $id);
                $this->addFlash('success', $this->translator->trans('second_factor.key_removed', [], 'core'));
            } catch (FactorRequiredException) {
                $this->addFlash('danger', $this->translator->trans('second_factor.key_remove_required', [], 'core'));
            }
        }

        return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/second-factor/codes', name: 'core_second_factor_codes', methods: ['POST'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function newCodes(Request $request): Response
    {
        $user = $this->principal();
        if (!$this->confirmed($request) || !$this->factors->has($user->key())) {
            return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
        }

        return $this->page($this->factors->newRecoveryCodes($user->key()));
    }

    /** True when the token and the password of the form are right; otherwise a message is flashed. */
    private function confirmed(Request $request): bool
    {
        $user = $this->principal();
        if (!$this->csrf->isTokenValid(new CsrfToken('second_factor_manage', (string) $request->request->get('_token', '')))) {
            $this->addFlash('danger', $this->translator->trans('second_factor.csrf', [], 'core'));

            return false;
        }
        if (!$user instanceof PasswordAuthenticatedUserInterface || !$this->hasher->isPasswordValid($user, (string) $request->request->get('password', ''))) {
            $this->addFlash('danger', $this->translator->trans('second_factor.password_wrong', [], 'core'));

            return false;
        }

        return true;
    }

    /** @param list<string> $newCodes codes to show once */
    private function page(array $newCodes): Response
    {
        $user = $this->principal();

        return $this->render('second_factor/index.html.twig', [
            'has' => $this->factors->has($user->key()),
            'totp' => $this->factors->hasTotp($user->key()),
            'keys' => $this->factors->keys($user->key()),
            'keysAvailable' => $this->securityKeys->available(),
            'left' => $this->factors->recoveryCodesLeft($user->key()),
            'newCodes' => $newCodes,
        ]);
    }

    #[Route('/system/second-factor/setup', name: 'core_second_factor_setup', methods: ['GET', 'POST'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function setup(Request $request): Response
    {
        return $this->flow($request, false, 'totp');
    }

    #[Route('/system/second-factor/keys/add', name: 'core_second_factor_key_add', methods: ['GET', 'POST'], options: ['login_only' => true])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function addKey(Request $request): Response
    {
        return $this->flow($request, false, SecurityKeys::KIND);
    }

    #[Route('/login/setup', name: SecondStep::ROUTE_SETUP, methods: ['GET', 'POST'], options: ['login_only' => true])]
    public function forced(Request $request): Response
    {
        if ($request->getSession()->get(SecondStep::SESSION_KEY) !== SecondStep::SETUP) {
            return $this->redirectToRoute($request->getSession()->get(SecondStep::SESSION_KEY) === SecondStep::CODE ? SecondStep::ROUTE_CODE : 'core_dashboard');
        }

        return $this->flow($request, true, 'totp');
    }

    #[Route('/login/setup/key', name: SecondStep::ROUTE_SETUP . '_key', methods: ['GET', 'POST'], options: ['login_only' => true])]
    public function forcedKey(Request $request): Response
    {
        if ($request->getSession()->get(SecondStep::SESSION_KEY) !== SecondStep::SETUP) {
            return $this->redirectToRoute($request->getSession()->get(SecondStep::SESSION_KEY) === SecondStep::CODE ? SecondStep::ROUTE_CODE : 'core_dashboard');
        }

        return $this->flow($request, true, SecurityKeys::KIND);
    }

    private function flow(Request $request, bool $forced, string $kind): Response
    {
        $user = $this->principal();
        $session = $request->getSession();
        if ($kind === SecurityKeys::KIND && !$this->securityKeys->available()) {
            return $this->redirectToRoute($forced ? SecondStep::ROUTE_SETUP : 'core_second_factor');
        }
        /** @var array{stage: string, codes: list<string>, secret: string, kind: string, challenge: string}|null $state */
        $state = $session->get(self::STATE_KEY);

        if (!$request->isMethod('POST') || $state === null || $state['kind'] !== $kind) {
            $codes = $this->factors->has($user->key()) ? [] : RecoveryCodes::generate();
            $state = ['stage' => 'password', 'codes' => $codes, 'secret' => Totp::newSecret(), 'kind' => $kind, 'challenge' => ''];
            if ($forced) {
                $state = $this->advance($state);
            }
            $session->set(self::STATE_KEY, $state);

            return $this->show($state, $forced, null);
        }

        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, (string) $request->request->get('_csrf_token', '')))) {
            return $this->show($state, $forced, 'csrf');
        }

        $error = null;
        switch ($state['stage']) {
            case 'password':
                if ($user instanceof PasswordAuthenticatedUserInterface && $this->hasher->isPasswordValid($user, (string) $request->request->get('password', ''))) {
                    $state = $this->advance($state);
                } else {
                    $error = 'password_wrong';
                }
                break;
            case 'codes':
                if ($request->request->get('saved') !== null) {
                    $state = $this->advance($state);
                } else {
                    $error = 'saved_missing';
                }
                break;
            case 'key':
                $label = trim((string) $request->request->get('name', ''));
                $answer = (string) $request->request->get('credential', '');
                if ($label === '' || mb_strlen($label) > 100) {
                    $error = 'key_name_invalid';
                } elseif ($answer === '') {
                    $error = 'key_missing';
                } elseif ($this->factors->addKey($user, $label, self::rawChallenge($state['challenge']), $answer, $state['codes'])) {
                    return $this->done($request, $forced, 'second_factor.key_done');
                } else {
                    $error = 'key_refused';
                }
                $state['challenge'] = self::newChallenge();
                break;
            default:
                if ($this->factors->addTotp($user->key(), $state['secret'], (string) $request->request->get('code', ''), $state['codes'])) {
                    return $this->done($request, $forced, 'second_factor.done');
                }
                $error = 'code_wrong';
        }
        $session->set(self::STATE_KEY, $state);

        return $this->show($state, $forced, $error);
    }

    /** The first factor is stored: the set-up ends. */
    private function done(Request $request, bool $forced, string $message): Response
    {
        $session = $request->getSession();
        $session->remove(self::STATE_KEY);
        if ($forced) {
            $session->remove(SecondStep::SESSION_KEY);
            $session->migrate(true);

            return $this->redirectToRoute('core_dashboard');
        }
        $this->addFlash('success', $this->translator->trans($message, [], 'core'));

        return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * The stage after the password or the codes: the codes while there are any to confirm, then the app or the key.
     *
     * @param array{stage: string, codes: list<string>, secret: string, kind: string, challenge: string} $state
     *
     * @return array{stage: string, codes: list<string>, secret: string, kind: string, challenge: string}
     */
    private function advance(array $state): array
    {
        if ($state['stage'] === 'password' && $state['codes'] !== []) {
            $state['stage'] = 'codes';
        } elseif ($state['kind'] === SecurityKeys::KIND) {
            $state['stage'] = 'key';
            $state['challenge'] = self::newChallenge();
        } else {
            $state['stage'] = 'app';
        }

        return $state;
    }

    private static function newChallenge(): string
    {
        return rtrim(strtr(base64_encode(SecurityKeys::newChallenge()), '+/', '-_'), '=');
    }

    private static function rawChallenge(string $challenge): string
    {
        return (string) base64_decode(strtr($challenge, '-_', '+/'), true);
    }

    /** @param array{stage: string, codes: list<string>, secret: string, kind: string, challenge: string} $state */
    private function show(array $state, bool $forced, ?string $error): Response
    {
        $user = $this->principal();
        $qr = '';
        if ($state['stage'] === 'app') {
            $name = $this->settings->get('club.name');
            $address = $user instanceof MailRecipientInterface ? trim((string) $user->mailAddress()) : '';
            $account = $address !== '' ? $address : $user->displayName();
            $qr = Totp::qrSvg(Totp::uri($state['secret'], is_string($name) && $name !== '' ? $name : 'Vereinshafen', $account));
        }

        $options = $state['stage'] === 'key' ? $this->factors->keyCreationOptions($user, self::rawChallenge($state['challenge'])) : '';

        return $this->render('second_factor/setup.html.twig', [
            'forced' => $forced,
            'kind' => $state['kind'],
            'options' => $options,
            'keysAvailable' => $this->securityKeys->available(),
            'stage' => $state['stage'],
            'codes' => $state['codes'],
            'secret' => implode(' ', str_split($state['secret'], 4)),
            'qr' => $qr,
            'error' => $error,
            'token' => $this->csrf->getToken(self::CSRF_ID)->getValue(),
        ], new Response(null, $error !== null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function principal(): PrincipalInterface
    {
        $user = $this->getUser();
        assert($user instanceof PrincipalInterface);

        return $user;
    }
}
