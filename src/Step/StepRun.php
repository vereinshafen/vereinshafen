<?php

namespace Vereinshafen\Core\Step;

use RuntimeException;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\LockFactory;
use Throwable;

/**
 * One run: state in <run dir>/<name>.json (written to a temporary name, then renamed),
 * lease "vereinshafen-run-<name>" in core__lock for the length of one request.
 */
final class StepRun
{
    public function __construct(
        private readonly string $name,
        private readonly string $runDir,
        private readonly LockFactory $locks,
        private readonly int $leaseSeconds = 60,
    ) {
    }

    /** Takes the lease (busy if taken, LockAcquiringException counts as taken), calls work() once, saves, releases. */
    public function advance(StepsInterface $steps): StepProgress
    {
        $names = $steps->steps();
        $total = count($names);
        $state = $this->load();
        $index = min($state['index'], $total);

        $lock = $this->locks->createLock('vereinshafen-run-' . $this->name, $this->leaseSeconds, false);
        try {
            $acquired = $lock->acquire(false);
        } catch (LockAcquiringException) {
            $acquired = false;
        }
        if (!$acquired) {
            return new StepProgress(StepStatus::Busy, $index, $total, $names[$index] ?? null, null);
        }

        try {
            // The state may have been changed by the request that held the lease before.
            $state = $this->load();
            $index = min($state['index'], $total);
            if ($index >= $total) {
                return new StepProgress(StepStatus::Done, $total, $total, null, null);
            }

            $step = $names[$index];
            try {
                $data = $steps->work($step, $state['data']);
            } catch (Throwable $e) {
                $this->save($index, $state['data'], $e->getMessage());

                return new StepProgress(StepStatus::Failed, $index, $total, $step, $e->getMessage());
            }

            if ($data === null) {
                ++$index;
                $this->save($index, null, null);
            } else {
                $this->save($index, $data, null);
            }

            if ($index >= $total) {
                return new StepProgress(StepStatus::Done, $total, $total, null, null);
            }

            return new StepProgress(StepStatus::Working, $index, $total, $names[$index], null);
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, mixed>|null the data the current step returned last */
    public function data(): ?array
    {
        return $this->load()['data'];
    }

    /** Forgets the state of the run. */
    public function reset(): void
    {
        @unlink($this->file());
    }

    /** @return array{index: int, data: array<string, mixed>|null, error: string|null} */
    private function load(): array
    {
        $json = @file_get_contents($this->file());
        $state = $json === false ? null : json_decode($json, true);
        if (!is_array($state)) {
            return ['index' => 0, 'data' => null, 'error' => null];
        }

        return [
            'index' => is_int($state['index'] ?? null) ? $state['index'] : 0,
            'data' => is_array($state['data'] ?? null) ? $state['data'] : null,
            'error' => is_string($state['error'] ?? null) ? $state['error'] : null,
        ];
    }

    /** @param array<string, mixed>|null $data */
    private function save(int $index, ?array $data, ?string $error): void
    {
        if (!is_dir($this->runDir) && !@mkdir($this->runDir, 0775, true) && !is_dir($this->runDir)) {
            throw new RuntimeException(sprintf('The folder "%s" cannot be created.', $this->runDir));
        }
        $temporary = $this->file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, json_encode(['index' => $index, 'data' => $data, 'error' => $error], JSON_THROW_ON_ERROR)) === false
            || !rename($temporary, $this->file())) {
            @unlink($temporary);
            throw new RuntimeException('The state of the run cannot be saved.');
        }
    }

    private function file(): string
    {
        return $this->runDir . '/' . $this->name . '.json';
    }
}
