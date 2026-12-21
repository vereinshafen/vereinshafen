<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Kernel;

/**
 * Where no process can be started, the decisions of ModuleManager are repeated in every request of a switch:
 * a job that has its result (in the order of the calls) gives it back, the first one without is asked of the
 * browser as a run request (ModuleRunDue).
 */
final class ModuleRunReplay
{
    /** @var list<array{ok: bool, output: string, error: string|null}>|null */
    private ?array $results = null;
    private int $next = 0;

    public function __construct(
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    /** @param list<array{ok: bool, output: string, error: string|null}> $results */
    public function begin(array $results): void
    {
        $this->results = $results;
        $this->next = 0;
    }

    public function end(): void
    {
        $this->results = null;
    }

    public function active(): bool
    {
        return $this->results !== null;
    }

    /** Whether the next job already has its result. */
    public function known(): bool
    {
        return isset($this->results[$this->next]);
    }

    /**
     * @param list<string> $args
     *
     * @throws ModuleCheckFailedException|ModuleRunDue
     */
    public function call(string $job, array $args, ModuleState $state): string
    {
        $result = $this->results[$this->next] ?? null;
        if ($result === null) {
            throw new ModuleRunDue($this->tokens()->create($job, $args, $state));
        }
        ++$this->next;
        if (!$result['ok']) {
            throw new ModuleCheckFailedException($result['error'] ?? 'The module work failed.');
        }

        return $result['output'];
    }

    public function tokens(): ModuleRunToken
    {
        return new ModuleRunToken($this->kernel->dataDir() . '/run');
    }
}
