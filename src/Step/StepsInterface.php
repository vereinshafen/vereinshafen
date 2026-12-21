<?php

namespace Vereinshafen\Core\Step;

/** Long work split into steps that each can be repeated. */
interface StepsInterface
{
    /** @return list<string> the names of the steps, fixed for one run */
    public function steps(): array;

    /**
     * Works on one step within one request.
     *
     * @param array<string, mixed>|null $data what the step returned last time, null at its start
     *
     * @return array<string, mixed>|null null when the step is done, otherwise the data to continue it with
     */
    public function work(string $step, ?array $data): ?array;
}
