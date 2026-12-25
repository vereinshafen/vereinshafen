<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Vereinshafen\Core\Security\PrincipalInterface;

/** The second step of the login: the code of the app, a security key or a recovery code (IAM-16, IAM-17). */
final class SecondStepController extends AbstractController
{
    private const string CSRF_ID = 'second_step';
    private const int SECONDS_PER_MINUTE = 60;
    private const string SESSION_OPTIONS = 'second_step_key_options';

    public function __construct(
        private readonly FactorCheck $check,
        private readonly SecondFactor $factors,
        private readonly SecurityKeys $securityKeys,
        private readonly CsrfTokenManagerInterface $csrf,
        #[Autowire(service: 'limiter.second_step_code')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/login/code', name: SecondStep::ROUTE_CODE, methods: ['GET', 'POST'], options: ['login_only' => true])]
    public function code(Request $request): Response
    {
        return $this->step($request, false);
    }

    #[Route('/login/recovery', name: SecondStep::ROUTE_RECOVERY, methods: ['GET', 'POST'], options: ['login_only' => true])]
    public function recovery(Request $request): Response
    {
        return $this->step($request, true);
    }

    #[Route('/login/key', name: 'core_second_step_key', methods: ['POST'], options: ['login_only' => true])]
    public function key(Request $request): Response
    {
        return $this->step($request, false, true);
    }

    private function step(Request $request, bool $recovery, bool $key = false): Response
    {
        $state = $request->getSession()->get(SecondStep::SESSION_KEY);
        if ($state === SecondStep::SETUP) {
            return $this->redirectToRoute(SecondStep::ROUTE_SETUP);
        }
        $user = $this->getUser();
        if ($state !== SecondStep::CODE || !$user instanceof PrincipalInterface) {
            return $this->redirectToRoute('core_dashboard');
        }

        $error = null;
        $minutes = null;
        if ($request->isMethod('POST')) {
            $given = (string) $request->request->get($key ? 'credential' : 'code', '');
            $limiter = $this->limiter->create($user->key());
            $limit = $limiter->consume();
            if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, (string) $request->request->get('_csrf_token', '')))) {
                $error = 'csrf';
            } elseif (!$limit->isAccepted()) {
                $error = 'throttled';
                $minutes = max(1, (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / self::SECONDS_PER_MINUTE));
            } elseif ($key ? $this->checkKey($request, $user->key(), $given) : ($recovery ? $this->check->useRecoveryCode($user->key(), $given) : $this->check->checkCode($user->key(), $given))) {
                $limiter->reset();
                $session = $request->getSession();
                $session->remove(SecondStep::SESSION_KEY);
                $session->migrate(true);

                return $this->redirectToRoute('core_dashboard');
            } else {
                $error = $key ? 'wrong_key' : 'wrong';
            }
        }

        $options = null;
        if (!$recovery) {
            $options = $this->securityKeys->requestOptions($user->key());
            $request->getSession()->set(self::SESSION_OPTIONS, $options);
        }

        return $this->render('second_factor/step.html.twig', [
            'recovery' => $recovery,
            'keyOptions' => $options,
            'showCode' => $recovery || $options === null || $this->factors->hasTotp($user->key()),
            'error' => $error,
            'minutes' => $minutes,
            'token' => $this->csrf->getToken(self::CSRF_ID)->getValue(),
        ], new Response(null, $error !== null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** The answer of the browser against the options kept in the session; they serve once. */
    private function checkKey(Request $request, string $principal, string $answer): bool
    {
        $session = $request->getSession();
        $options = $session->get(self::SESSION_OPTIONS);
        $session->remove(self::SESSION_OPTIONS);

        return is_string($options) && $answer !== '' && $this->securityKeys->checkAssertion($principal, $options, $answer);
    }
}
