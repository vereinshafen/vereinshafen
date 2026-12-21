<?php

namespace Vereinshafen\Login;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Settings\SettingsContributorInterface;

/** The card with the switch "Mitglieder-Anmeldung". */
final class MemberLoginSwitch implements SettingsContributorInterface
{
    private const string FORM = 'login_member_login';

    public function __construct(
        private readonly Settings $settings,
        private readonly LoginAccess $access,
        private readonly Environment $twig,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    public function key(): string
    {
        return LoginAccess::SWITCH;
    }

    public function right(): string
    {
        return 'core.modules.manage';
    }

    public function render(): string
    {
        return $this->twig->render('@Login/settings/_member_login.html.twig', ['form' => self::FORM, 'enabled' => $this->access->enabled()]);
    }

    public function handle(Request $request): bool
    {
        if ($request->request->get('form') !== self::FORM) {
            return false;
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::FORM, (string) $request->request->get('_token')))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        $this->settings->set(LoginAccess::SWITCH, $request->request->getBoolean('member_login'));

        return true;
    }
}
