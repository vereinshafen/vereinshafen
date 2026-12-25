<?php

namespace Vereinshafen\Fixture\Acting;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Setup\SetupCompleted;
use Vereinshafen\Fixture\Acting\Probe\ActorLog;
use Vereinshafen\Members\Member\MemberDeleted;
use Vereinshafen\Members\Member\MemberSaved;

/** Records who acts when the core tells the module of a setup, a deleted and a saved member. */
final readonly class EventRecorder
{
    public function __construct(private ActorLog $log)
    {
    }

    #[AsEventListener]
    public function setupCompleted(SetupCompleted $event): void
    {
        $this->log->event('SetupCompleted');
    }

    #[AsEventListener]
    public function memberDeleted(MemberDeleted $event): void
    {
        $this->log->event('MemberDeleted');
    }

    #[AsEventListener]
    public function memberSaved(MemberSaved $event): void
    {
        $this->log->event('MemberSaved');
    }
}
