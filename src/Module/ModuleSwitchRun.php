<?php

namespace Vereinshafen\Core\Module;

use Throwable;
use Vereinshafen\Core\Step\StepsInterface;

/**
 * The switch of a module as a StepRun "module-<id>" with one step, used where no process can be started.
 * Every call repeats ModuleManager's decisions with the results of the run requests so far, until one more
 * run request is due (its token is in the data) or the switch is done.
 */
final class ModuleSwitchRun implements StepsInterface
{
    private ?ModuleStatus $status = null;
    private ?Throwable $failure = null;

    public function __construct(
        private readonly ModuleManager $modules,
        private readonly ModuleRunReplay $replay,
        private readonly string $id,
        private readonly bool $on,
        private readonly bool $ended = false,
    ) {
    }

    public function steps(): array
    {
        return ['switch'];
    }

    public function work(string $step, ?array $data): ?array
    {
        $results = is_array($data['results'] ?? null) ? array_values($data['results']) : [];
        $token = is_string($data['token'] ?? null) ? $data['token'] : null;
        if ($token !== null) {
            $result = $this->replay->tokens()->result($token, $this->ended);
            if ($result === null) {
                return ['token' => $token, 'results' => $results];
            }
            $results[] = ['ok' => $result->ok, 'output' => $result->output, 'error' => $result->error];
        }

        $this->replay->begin($results);
        try {
            $this->status = $this->on ? $this->modules->enable($this->id) : $this->modules->disable($this->id);
        } catch (ModuleRunDue $due) {
            return ['token' => $due->token, 'results' => $results];
        } catch (Throwable $e) {
            $this->failure = $e;
        } finally {
            $this->replay->end();
        }

        return null;
    }

    /**
     * What the switch ended with, in the request that did the last step.
     *
     * @throws Throwable the refusal of the manager
     */
    public function status(): ?ModuleStatus
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->status;
    }
}
