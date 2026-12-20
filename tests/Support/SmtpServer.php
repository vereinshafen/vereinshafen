<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * A mail server on 127.0.0.1 that follows a script, for tests of the real
 * transport. It closes a connection instead of staying silent, so no test
 * waits for a time limit. Stop it at the end of the test.
 */
final class SmtpServer
{
    public const string CLOSE = 'close';
    private const int START_SECONDS = 10;

    private function __construct(private readonly Process $process, public readonly int $port)
    {
    }

    /** @param array<string, string> $replies first four letters of a command, or "." for the end of the data => reply in place of the usual one, or CLOSE */
    public static function start(array $replies = []): self
    {
        $php = (new PhpExecutableFinder())->find();
        Assert::assertIsString($php);
        $process = new Process(
            [$php, __DIR__ . '/smtp-server.php', json_encode($replies, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT)],
            timeout: self::START_SECONDS
        );
        $process->start();
        $started = $process->waitUntil(static fn(string $type, string $output): bool => str_contains($output, "\n"));
        Assert::assertTrue($started, 'The mail server of the test does not start: ' . $process->getErrorOutput());

        return new self($process, (int) $process->getOutput());
    }

    /** @return list<string> the commands received so far, shortened to four letters; "." is the end of the data */
    public function commands(): array
    {
        return array_slice(explode("\n", trim($this->process->getOutput())), 1);
    }

    /** Nothing listens on the port any more. */
    public function stop(): void
    {
        $this->process->stop(1);
    }
}
