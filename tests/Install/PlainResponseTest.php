<?php

namespace Vereinshafen\Core\Tests\Install;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Version;

/** The pages answered before the kernel, as a web server sends them: through PHP's built-in server. */
final class PlainResponseTest extends TestCase
{
    /** Deadline for the server to start and for each request. */
    private const int SECONDS = 15;

    private string $dataDir;

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/vereinshafen-plain-' . bin2hex(random_bytes(6));
        mkdir($this->dataDir . '/emergency', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dataDir);
    }

    #[Test]
    public function SEC_02_PlainPagesCarrySecurityHeaders(): void
    {
        file_put_contents($this->dataDir . '/installed.json', json_encode(['version' => Version::CURRENT]));
        file_put_contents($this->dataDir . '/emergency/maintenance', '');

        [$status, $headers, $body] = $this->request('/', ['VEREINSHAFEN_DATA_DIR' => $this->dataDir]);

        self::assertSame(503, $status, $body);
        self::assertStringContainsStringIgnoringCase('Wartung', $body, 'The answer is not the maintenance page.');
        self::assertSame('SAMEORIGIN', $headers['x-frame-options'] ?? null);
        $policy = $headers['content-security-policy'] ?? '';
        self::assertStringContainsString("frame-ancestors 'self'", $policy, 'The policy does not keep the page out of foreign frames.');
        self::assertStringContainsString("script-src 'none'", $policy, 'The policy allows scripts on a page without scripts.');
        self::assertSame('nosniff', $headers['x-content-type-options'] ?? null);
        self::assertSame('same-origin', $headers['referrer-policy'] ?? null);
        self::assertArrayNotHasKey('x-powered-by', $headers, 'The page names the PHP version.');
    }

    /**
     * One GET request to public/index.php of this application through PHP's built-in web server.
     *
     * @param array<string, string> $env added to the environment of the server
     *
     * @return array{int, array<string, string>, string} the status, the headers by lower-case name, the body
     */
    private function request(string $path, array $env): array
    {
        $projectDir = dirname(__DIR__, 2);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket, 'No free port.');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        // A production php.ini hides the process environment from a cli-server request; variables_order restores it.
        $server = new Process([PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', $address, '-t', $projectDir . '/public', $projectDir . '/public/index.php'], $projectDir . '/public', $env, null, 2 * self::SECONDS);
        $server->start();
        try {
            $deadline = microtime(true) + self::SECONDS;
            while (($connection = @stream_socket_client('tcp://' . $address, $errorCode, $errorText, 1)) === false) {
                self::assertTrue($server->isRunning(), 'The built-in server stopped: ' . $server->getErrorOutput());
                self::assertLessThan($deadline, microtime(true), 'The built-in server did not start in time.');
                usleep(50000);
            }
            fclose($connection);

            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => self::SECONDS, 'follow_location' => 0]]);
            $body = (string) file_get_contents('http://' . $address . $path, false, $context);
            $lines = http_get_last_response_headers() ?? [];
        } finally {
            $server->stop(0);
        }

        self::assertNotSame([], $lines, 'The server sent no answer.');
        self::assertSame(1, preg_match('~^HTTP/\S+ (\d{3})~', $lines[0], $match), 'The answer has no status line.');
        $headers = [];
        foreach (array_slice($lines, 1) as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $headers[strtolower(trim($name))] = trim($value);
        }

        return [(int) ($match[1] ?? 0), $headers, $body];
    }
}
