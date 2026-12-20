<?php

namespace Vereinshafen\Core\Mail;

/** At most $count mails per period; the period starts with the first mail sent in it. */
final readonly class MailLimit
{
    public function __construct(public int $count, public MailLimitPeriod $period)
    {
    }
}
