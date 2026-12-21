<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Settings\SettingsContributorInterface;

/** The card with the switch "Eigene Daten bearbeiten". */
final class SelfServiceSwitch implements SettingsContributorInterface
{
    private const string FORM = 'members_self_service';

    public function __construct(
        private readonly Settings $settings,
        private readonly SelfServiceAccess $access,
        private readonly Environment $twig,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    public function key(): string
    {
        return SelfServiceAccess::SWITCH;
    }

    public function right(): string
    {
        return 'core.modules.manage';
    }

    public function render(): string
    {
        return $this->twig->render('@Members/settings/_self_service.html.twig', ['form' => self::FORM, 'enabled' => $this->access->enabled()]);
    }

    public function handle(Request $request): bool
    {
        if ($request->request->get('form') !== self::FORM) {
            return false;
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::FORM, (string) $request->request->get('_token')))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        $this->settings->set(SelfServiceAccess::SWITCH, $request->request->getBoolean('self_service'));

        return true;
    }
}
