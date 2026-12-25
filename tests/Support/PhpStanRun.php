<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs the linter as the build does: PHPStan as a child process with the project's phpstan.dist.neon, over
 * planted files written to a folder of the system temp folder, which lies outside the paths the linter reads.
 * One run covers every planted file of a test class; the errors are then looked up per file.
 */
final class PhpStanRun
{
    private const int SECONDS = 120;

    /**
     * @param list<array{identifier: string|null, file: string, line: int, message: string}> $errors
     */
    private function __construct(private readonly array $errors)
    {
    }

    /**
     * @param array<string, string> $files path relative to the fixture folder => PHP code
     */
    public static function over(array $files): self
    {
        $projectDir = dirname(__DIR__, 2);
        $filesystem = new Filesystem();
        $dir = sys_get_temp_dir() . '/vereinshafen-linter-' . bin2hex(random_bytes(6));
        foreach ($files as $name => $code) {
            $filesystem->dumpFile($dir . '/' . $name, $code);
        }
        $root = (string) realpath($dir);

        try {
            $process = new Process(
                [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '-c', 'phpstan.dist.neon', '--no-progress', '--error-format=json', '--memory-limit=1G', $root],
                $projectDir,
                null,
                null,
                self::SECONDS
            );
            $process->run();
        } finally {
            $filesystem->remove($dir);
        }

        Assert::assertContains($process->getExitCode(), [0, 1], 'PHPStan did not finish its analysis: ' . $process->getErrorOutput() . $process->getOutput());
        $report = json_decode($process->getOutput(), true);
        Assert::assertIsArray($report, 'PHPStan gave no JSON report: ' . $process->getOutput() . $process->getErrorOutput());
        Assert::assertSame([], $report['errors'] ?? [], 'PHPStan reported errors outside the files.');

        $errors = [];
        foreach (is_array($report['files'] ?? null) ? $report['files'] : [] as $path => $file) {
            foreach (is_array($file) && is_array($file['messages'] ?? null) ? $file['messages'] : [] as $message) {
                if (!is_array($message)) {
                    continue;
                }
                $errors[] = [
                    'identifier' => is_string($message['identifier'] ?? null) ? $message['identifier'] : null,
                    'file' => ltrim(substr((string) $path, strlen($root)), '/'),
                    'line' => is_int($message['line'] ?? null) ? $message['line'] : 0,
                    'message' => is_string($message['message'] ?? null) ? $message['message'] : '',
                ];
            }
        }

        return new self($errors);
    }

    /**
     * @return list<array{identifier: string|null, file: string, line: int, message: string}> the errors of one planted file
     */
    public function errorsIn(string $file): array
    {
        return array_values(array_filter($this->errors, static fn(array $error): bool => $error['file'] === $file));
    }

    /**
     * @return list<int> the lines of one planted file reported with this identifier, in ascending order
     */
    public function linesWith(string $identifier, string $file): array
    {
        $lines = array_map(
            static fn(array $error): int => $error['line'],
            array_filter($this->errorsIn($file), static fn(array $error): bool => $error['identifier'] === $identifier)
        );
        sort($lines);

        return $lines;
    }

    /**
     * @return list<int> the lines of the code that carry the marker, in ascending order
     */
    public static function linesMarked(string $code, string $marker = '// planted'): array
    {
        $lines = [];
        foreach (explode("\n", $code) as $index => $line) {
            if (str_contains($line, $marker)) {
                $lines[] = $index + 1;
            }
        }

        return $lines;
    }
}
