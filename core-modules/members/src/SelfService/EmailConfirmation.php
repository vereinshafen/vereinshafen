<?php

namespace Vereinshafen\Members\SelfService;

/** What opening a confirmation link of a new e-mail address led to. */
enum EmailConfirmation
{
    case Confirmed;
    case Invalid;
    case Taken;
}
