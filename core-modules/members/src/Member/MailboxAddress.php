<?php

namespace Vereinshafen\Members\Member;

use Attribute;
use Symfony\Component\Validator\Constraint;

/** The value is an e-mail address that the mail module accepts. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class MailboxAddress extends Constraint
{
}
