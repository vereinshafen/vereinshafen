<?php

namespace Vereinshafen\Core\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Core\Settings\SettingsContributorInterface;

/** The entries of the core. */
final class CoreMenu implements MenuContributorInterface
{
    /** @param iterable<SettingsContributorInterface> $cards */
    public function __construct(
        #[AutowireIterator('vereinshafen.settings')]
        private readonly iterable $cards,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function items(): iterable
    {
        yield new MenuItem('layout.menu.dashboard', 'core', 'core_dashboard', 'home', MenuItem::CLUB, 0);
        yield new MenuItem('layout.menu.areas', 'core', 'core_area_index', 'inbox', MenuItem::SYSTEM, 10, 'core.roles.manage');
        yield new MenuItem('layout.menu.roles', 'core', 'core_role_index', 'user-circle', MenuItem::SYSTEM, 20, 'core.roles.manage');
        yield new MenuItem('layout.menu.modules', 'core', 'core_module_index', 'puzzle', MenuItem::SYSTEM, 30, 'core.modules.manage');
        yield new MenuItem('layout.menu.mail', 'core', 'core_mail_index', 'mail', MenuItem::SYSTEM, 40, 'core.mail.manage', [
            new MenuItem('layout.menu.mail_templates', 'core', 'core_mail_template_index', 'mail', right: 'core.mail.manage', activeRoutes: ['core_mail_template_edit']),
            new MenuItem('layout.menu.mail_frame', 'core', 'core_mail_frame', 'mail', right: 'core.mail.manage'),
            new MenuItem('layout.menu.mail_settings', 'core', 'core_mail_settings', 'mail', right: 'core.mail.manage'),
        ]);
        yield new MenuItem('layout.menu.background', 'core', 'core_background', 'send', MenuItem::SYSTEM, 45, 'ROLE_ADMIN');
        yield new MenuItem('layout.menu.backup', 'core', 'core_backup', 'download', MenuItem::SYSTEM, 47, 'core.backup');
        foreach ($this->cards as $card) {
            if ($this->authorization->isGranted($card->right())) {
                yield new MenuItem('layout.menu.settings', 'core', 'core_settings', 'settings', MenuItem::SYSTEM, 50);

                break;
            }
        }
    }
}
