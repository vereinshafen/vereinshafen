<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Mail\MailStateChanged;
use Vereinshafen\Members\Member\MemberDeleted;

final readonly class MailingListener
{
    public function __construct(private MailingTracker $tracker)
    {
    }

    #[AsEventListener]
    public function mailChanged(MailStateChanged $event): void
    {
        if ($event->reference !== null && str_starts_with($event->reference, 'mass_mail:')) {
            $this->tracker->follow($event->id, $event->state);
        }
    }

    #[AsEventListener]
    public function memberDeleted(MemberDeleted $event): void
    {
        $this->tracker->clearDeleted();
    }
}
