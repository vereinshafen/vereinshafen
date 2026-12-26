<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Settings\SettingsContributorInterface;

/** The card with the switch "Eigene Daten bearbeiten". */
final class SelfServiceSwitch implements SettingsContributorInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SelfServiceAccess $access,
        private readonly Environment $twig,
        private readonly Actor $actor,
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
        return $this->twig->render('@Members/settings/_self_service.html.twig', ['enabled' => $this->access->enabled()]);
    }

    public function handle(Request $request): bool
    {
        $this->actor->require($this->right());
        $this->settings->set(SelfServiceAccess::SWITCH, $request->request->getBoolean('self_service'));

        return true;
    }
}
