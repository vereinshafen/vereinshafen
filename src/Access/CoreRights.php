<?php

namespace Vereinshafen\Core\Access;

/** The rights of the core's own tasks. */
final class CoreRights implements RightProviderInterface
{
    public const string ROLES_GRANT = 'core.roles.grant';
    public const string ROLES_MANAGE = 'core.roles.manage';
    public const string MAIL_MANAGE = 'core.mail.manage';
    public const string MODULES_MANAGE = 'core.modules.manage';
    public const string BACKUP = 'core.backup';
    public const string SECOND_FACTOR_RESET = 'core.second_factor.reset';

    public function rights(): iterable
    {
        yield new Right(self::ROLES_GRANT, 'right.roles_grant', true);
        yield new Right(self::ROLES_MANAGE, 'right.roles_manage', false);
        yield new Right(self::MAIL_MANAGE, 'right.mail_manage', false);
        yield new Right(self::MODULES_MANAGE, 'right.modules_manage', false);
        yield new Right(self::BACKUP, 'right.backup', false);
        yield new Right(self::SECOND_FACTOR_RESET, 'right.second_factor_reset', false);
    }
}
