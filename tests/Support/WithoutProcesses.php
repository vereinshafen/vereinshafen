<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\Process\Process;
use Vereinshafen\Core\Module\ModuleRunRequest;

/**
 * For tests of a web space that cannot start processes: a test runs itself again in a PHP with proc_open disabled
 * and, there, does what the Stimulus controller "module-run" does with the address of a run request.
 */
trait WithoutProcesses
{
    /** Runs the test the filter selects, from the test file given, in a PHP that cannot start processes. */
    protected static function runWithoutProcesses(string $filter, string $file): void
    {
        $projectDir = dirname(__DIR__, 2);
        $child = new Process(
            [PHP_BINARY, '-d', 'disable_functions=proc_open', $projectDir . '/bin/phpunit', '--filter', $filter, $file],
            $projectDir,
            timeout: 120,
        );
        $child->run();
        $output = $child->getOutput() . $child->getErrorOutput();
        self::assertTrue($child->isSuccessful(), "The run without processes failed:\n" . $output);
        self::assertStringContainsString('OK (1 test', $output, "The run without processes did not run this case:\n" . $output);
    }

    /** Hands the address of a run request (/system/modules/run/<token>) to the run request, as the front controller does. */
    protected static function runRequest(string $url): void
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        self::assertMatchesRegularExpression('~^/system/modules/run/[0-9a-f]+$~', $path);
        $databaseUrl = $_SERVER['DATABASE_URL'] ?? '';
        $response = ModuleRunRequest::handle(dirname(__DIR__, 2), ['DATABASE_URL' => is_string($databaseUrl) ? $databaseUrl : ''], basename($path));
        self::assertNotSame(404, $response->status, 'The run request refused the token the page named.');
    }
}
