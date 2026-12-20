<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;

/** A mass mail as the dashboard box shows it; $recipients leaves out the members without an address. */
final readonly class LatestMailing
{
    public function __construct(
        public int $id,
        public string $subject,
        public MailingState $state,
        public DateTimeImmutable $date,
        public int $recipients,
        public int $failed,
        public int $unclear,
    ) {
    }
}
