<?php

namespace Vereinshafen\Core\Step;

final readonly class StepProgress
{
    public function __construct(
        public StepStatus $status,
        public int $done,      // steps finished
        public int $total,
        public ?string $step,  // the step being worked on or failed
        public ?string $error, // the message of a failed step
    ) {
    }
}
