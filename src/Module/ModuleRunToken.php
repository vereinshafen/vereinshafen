<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/**
 * <data dir>/run/<token>.json: {"job", "args", "state": <ModuleState json>, "created", "started", "result"}.
 * A token is valid 10 minutes and used once.
 */
final class ModuleRunToken
{
    public const int LIFETIME = 600;
    public const int RUNNING_LIMIT = 120;

    public function __construct(private readonly string $runDir)
    {
    }

    /** @param list<string> $args */
    public function create(string $job, array $args, ModuleState $state): string
    {
        $token = bin2hex(random_bytes(32));
        if (!is_dir($this->runDir) && !@mkdir($this->runDir, 0775, true) && !is_dir($this->runDir)) {
            throw new RuntimeException('The folder for module runs cannot be created.');
        }
        $this->write($token, [
            'job' => $job,
            'args' => $args,
            'state' => $state->toJson(),
            'created' => time(),
            'started' => null,
            'result' => null,
        ]);

        return $token;
    }

    /**
     * Marks the run as started and returns it; null for an unknown, used or expired token.
     *
     * @return array{job: string, args: list<string>, state: ModuleState}|null
     */
    public function claim(string $token, ?int $now = null): ?array
    {
        $now ??= time();
        $file = $this->file($token);
        if ($file === null || !is_file($file) || ($handle = fopen($file, 'r+')) === false) {
            return null;
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                return null;
            }
            $run = json_decode((string) stream_get_contents($handle), true);
            if (!is_array($run) || ($run['started'] ?? null) !== null || !is_int($run['created'] ?? null) || $run['created'] < $now - self::LIFETIME) {
                return null;
            }
            $run['started'] = $now;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($run, JSON_THROW_ON_ERROR));
            fflush($handle);

            return [
                'job' => is_string($run['job'] ?? null) ? $run['job'] : '',
                'args' => array_values(array_map('strval', is_array($run['args'] ?? null) ? $run['args'] : [])),
                'state' => ModuleState::fromJson(is_string($run['state'] ?? null) ? $run['state'] : ''),
            ];
        } finally {
            fclose($handle);
        }
    }

    /** Whether the run request of the token is still to come. */
    public function due(string $token): bool
    {
        $run = $this->read($token);

        return $run !== null && ($run['started'] ?? null) === null;
    }

    public function store(string $token, ModuleRunResult $result): void
    {
        $run = $this->read($token);
        if ($run === null) {
            return;
        }
        $run['result'] = ['ok' => $result->ok, 'output' => $result->output, 'error' => $result->error];
        $this->write($token, $run);
    }

    /** null while running; a failure when started without result and $ended or older than 120 s, when never started and $ended or expired, or unknown. */
    public function result(string $token, bool $ended, ?int $now = null): ?ModuleRunResult
    {
        $run = $this->read($token);
        if ($run === null) {
            return new ModuleRunResult(false, '', 'The run of the module work is unknown.');
        }
        $result = $run['result'] ?? null;
        if (is_array($result)) {
            return new ModuleRunResult(($result['ok'] ?? false) === true, is_string($result['output'] ?? null) ? $result['output'] : '', is_string($result['error'] ?? null) ? $result['error'] : null);
        }
        $started = $run['started'] ?? null;
        if ($started === null && ($ended || (is_int($run['created'] ?? null) && $run['created'] < ($now ?? time()) - self::LIFETIME))) {
            // The run request never came (or was refused): nobody will do the work.
            return new ModuleRunResult(false, '', 'The module work was not started.');
        }
        if (is_int($started) && ($ended || ($now ?? time()) - $started >= self::RUNNING_LIMIT)) {
            return new ModuleRunResult(false, '', 'The module work ended without a result.');
        }

        return null;
    }

    private function file(string $token): ?string
    {
        return preg_match('/^[0-9a-f]{64}$/', $token) === 1 ? $this->runDir . '/' . $token . '.json' : null;
    }

    /** @return array<mixed>|null */
    private function read(string $token): ?array
    {
        $file = $this->file($token);
        $run = $file !== null && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($run) ? $run : null;
    }

    /** @param array<mixed> $run */
    private function write(string $token, array $run): void
    {
        $file = (string) $this->file($token);
        $temporary = $file . '.tmp' . bin2hex(random_bytes(4));
        file_put_contents($temporary, json_encode($run, JSON_THROW_ON_ERROR));
        rename($temporary, $file);
    }
}
