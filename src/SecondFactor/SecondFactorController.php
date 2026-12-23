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
 * The page "Zweiter Faktor" and the set-up of the authenticator app, also the forced one after the
 * password (IAM-12, IAM-17, IAM-18). The codes and the secret live in the session until the first code is right.
 */
final class SecondFactorController extends AbstractController
{
    private const string STATE_KEY = 'core.second_factor_setup';
    private const string CSRF_ID = 'second_factor_setup';

    public function __construct(
        private readonly SecondFactor $factors,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Settings $settings,
        private readonly TranslatorInterface $translator,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/system/second-factor', name: 'core_second_factor', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function index(): Response
    {
        return $this->page([]);
    }

    #[Route('/system/second-factor/remove', name: 'core_second_factor_remove', methods: ['POST'])]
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

    #[Route('/system/second-factor/codes', name: 'core_second_factor_codes', methods: ['POST'])]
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
            'left' => $this->factors->recoveryCodesLeft($user->key()),
            'newCodes' => $newCodes,
        ]);
    }

    #[Route('/system/second-factor/setup', name: 'core_second_factor_setup', methods: ['GET', 'POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function setup(Request $request): Response
    {
        return $this->flow($request, false);
    }

    #[Route('/login/setup', name: SecondStep::ROUTE_SETUP, methods: ['GET', 'POST'])]
    public function forced(Request $request): Response
    {
        if ($request->getSession()->get(SecondStep::SESSION_KEY) !== SecondStep::SETUP) {
            return $this->redirectToRoute($request->getSession()->get(SecondStep::SESSION_KEY) === SecondStep::CODE ? SecondStep::ROUTE_CODE : 'core_dashboard');
        }

        return $this->flow($request, true);
    }

    private function flow(Request $request, bool $forced): Response
    {
        $user = $this->principal();
        $session = $request->getSession();
        /** @var array{stage: string, codes: list<string>, secret: string}|null $state */
        $state = $session->get(self::STATE_KEY);

        if (!$request->isMethod('POST') || $state === null) {
            $codes = $this->factors->has($user->key()) ? [] : RecoveryCodes::generate();
            $stage = $forced ? ($codes === [] ? 'app' : 'codes') : 'password';
            $state = ['stage' => $stage, 'codes' => $codes, 'secret' => Totp::newSecret()];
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
                    $state['stage'] = $state['codes'] === [] ? 'app' : 'codes';
                } else {
                    $error = 'password_wrong';
                }
                break;
            case 'codes':
                if ($request->request->get('saved') !== null) {
                    $state['stage'] = 'app';
                } else {
                    $error = 'saved_missing';
                }
                break;
            default:
                if ($this->factors->addTotp($user->key(), $state['secret'], (string) $request->request->get('code', ''), $state['codes'])) {
                    $session->remove(self::STATE_KEY);
                    if ($forced) {
                        $session->remove(SecondStep::SESSION_KEY);
                        $session->migrate(true);

                        return $this->redirectToRoute('core_dashboard');
                    }
                    $this->addFlash('success', $this->translator->trans('second_factor.done', [], 'core'));

                    return $this->redirectToRoute('core_second_factor', [], Response::HTTP_SEE_OTHER);
                }
                $error = 'code_wrong';
        }
        $session->set(self::STATE_KEY, $state);

        return $this->show($state, $forced, $error);
    }

    /** @param array{stage: string, codes: list<string>, secret: string} $state */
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

        return $this->render('second_factor/setup.html.twig', [
            'forced' => $forced,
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
