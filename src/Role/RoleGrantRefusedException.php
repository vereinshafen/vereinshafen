<?php

namespace Vereinshafen\Core\Role;

use RuntimeException;

/** The message is a translation key of the domain "core". */
final class RoleGrantRefusedException extends RuntimeException
{
    public const string NOT_ALLOWED = 'role.grant.not_allowed';
    public const string AREA_NOT_ALLOWED = 'role.grant.area_not_allowed';
    public const string AREA_UNKNOWN = 'role.grant.area_unknown';
    public const string DUPLICATE = 'role.grant.duplicate';
    public const string UNKNOWN_GRANT = 'role.grant.unknown_grant';
}
