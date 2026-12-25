<?php

namespace Vereinshafen\Fixture\Acting\Probe;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Tests\Support\ActingProbe;

/**
 * Appends who acts to the probe file in the data directory, so that what
 * child processes and later kernels record is seen too (format: ActingProbe).
 */
final class ActorLog
{
    /** Asking who acts may itself reach the database; that is not a write of the step. */
    private static bool $busy = false;

    public function __construct(
        private readonly Actor $actor,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    /** Records the statement when it writes, with the table it writes to. */
    public function statement(string $sql): void
    {
        $table = ActingProbe::writtenTable($sql);
        if ($table !== null) {
            $this->append(ActingProbe::WRITE, $table);
        }
    }

    public function event(string $name): void
    {
        $this->append(ActingProbe::EVENT, $name);
    }

    private function append(string $kind, string $what): void
    {
        if (self::$busy) {
            return;
        }
        self::$busy = true;
        try {
            $actor = $this->actor->principal()?->key() ?? ActingProbe::NOBODY;
        } finally {
            self::$busy = false;
        }
        $folder = $this->kernel->dataDir();
        if (is_dir($folder)) {
            file_put_contents($folder . '/' . ActingProbe::FILE, implode("\t", [$kind, $actor, $what]) . "\n", FILE_APPEND | LOCK_EX);
        }
    }
}
