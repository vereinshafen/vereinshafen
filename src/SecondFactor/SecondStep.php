<?php

namespace Vereinshafen\Core\SecondFactor;

/** The state of the second login step, kept in the session between the password and the code. */
final class SecondStep
{
    /** Session key; the value is CODE (a factor is set up) or SETUP (the set-up is required). */
    public const string SESSION_KEY = 'core.second_step';
    public const string CODE = 'code';
    public const string SETUP = 'setup';

    public const string ROUTE_PREFIX = 'core_second_step';
    public const string ROUTE_CODE = 'core_second_step';
    public const string ROUTE_RECOVERY = 'core_second_step_recovery';
    public const string ROUTE_SETUP = 'core_second_step_setup';
}
