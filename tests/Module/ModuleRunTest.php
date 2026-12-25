<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Install\PlainResponse;
use Vereinshafen\Core\Module\ModuleRunRequest;
use Vereinshafen\Core\Module\ModuleRunToken;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;

/** The request /system/modules/run/{token}, which does the work of a module process where no process can be started. */
#[SkipDatabaseRollback]
#[WritesPublicAssets]
final class ModuleRunTest extends ModuleTestCase
{
    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        foreach (['check', 'migrate', 'assets', 'used token', 'expired token', 'unknown token', 'exception'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('cases')]
    public function HOST_09_RunsTheJobOfAToken(string $case): void
    {
        $tokens = new ModuleRunToken(self::runDir());
        if ($case === 'unknown token') {
            self::assertSame(404, self::request(bin2hex(random_bytes(32)))->status);

            return;
        }

        $id = $case === 'exception' ? 'broken_service' : 'alpha';
        $candidate = self::install(on: [], off: [$id])->with(self::entry($id));

        switch ($case) {
            case 'check':
            case 'exception':
                $token = $tokens->create('check', [], $candidate);
                self::assertNotSame(404, self::request($token)->status);
                $result = $tokens->result($token, false);
                self::assertNotNull($result, 'The run stored no result.');
                if ($case === 'check') {
                    self::assertTrue($result->ok, 'The check of a healthy module failed: ' . $result->error);
                    self::assertNull($result->error);
                } else {
                    // The broken service exists only in the candidate set: the failure shows that it was checked.
                    self::assertFalse($result->ok, 'The check passed a broken module.');
                    self::assertStringContainsString('fixture.not_there', (string) $result->error);
                }
                break;

            case 'migrate':
                $token = $tokens->create('migrate', ['alpha'], $candidate);
                self::assertNotSame(404, self::request($token)->status);
                $result = $tokens->result($token, false);
                self::assertNotNull($result, 'The run stored no result.');
                self::assertTrue($result->ok, 'The migration failed: ' . $result->error);
                self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['alpha__item']), 'The migration of the module did not run.');
                break;

            case 'assets':
                self::assertAssetsCompiled($tokens, self::withStyles());
                break;

            case 'used token':
                $token = $tokens->create('check', [], $candidate);
                self::assertNotSame(404, self::request($token)->status);
                self::assertSame(404, self::request($token)->status, 'A token was used twice.');
                break;

            case 'expired token':
                $token = $tokens->create('check', [], $candidate);
                self::changeRun($token, static fn(array $run): array => ['created' => time() - 601] + $run);
                self::assertSame(404, self::request($token)->status, 'A token older than 10 minutes was accepted.');
                self::assertNull(self::runFile($token)['started'] ?? null, 'The expired token started its job.');
                break;
        }
    }

    #[Test]
    public function HOST_09_UnfinishedRunFails(): void
    {
        $candidate = self::install(on: [], off: ['alpha'])->with(self::entry('alpha'));
        $tokens = new ModuleRunToken(self::runDir());
        $token = $tokens->create('check', [], $candidate);
        // A request that started the job and was killed before it stored a result.
        $started = time();
        self::changeRun($token, static fn(array $run): array => ['started' => $started] + $run);

        self::assertNull($tokens->result($token, false, $started), 'A running job counts as ended.');
        self::assertNull($tokens->result($token, false, $started + 119), 'A running job failed before 120 seconds.');

        $ended = $tokens->result($token, true, $started + 1);
        self::assertNotNull($ended, 'The end the browser reported did not end the run.');
        self::assertFalse($ended->ok, 'A run without result counts as successful.');

        $late = $tokens->result($token, false, $started + 121);
        self::assertNotNull($late, 'A run without result after 120 seconds is still running.');
        self::assertFalse($late->ok, 'A run without result counts as successful.');
    }

    /** Compiles the assets of the candidate into public/assets of the application, which is removed again if it was not there. */
    private static function assertAssetsCompiled(ModuleRunToken $tokens, ModuleState $candidate): void
    {
        $directory = dirname(__DIR__, 2) . '/public/assets';
        if (is_dir($directory)) {
            self::markTestSkipped('public/assets exists already and would be changed by compiling.');
        }
        try {
            $token = $tokens->create('assets', [], $candidate);
            self::assertNotSame(404, self::request($token)->status);
            $result = $tokens->result($token, false);
            self::assertNotNull($result, 'The run stored no result.');
            self::assertTrue($result->ok, 'Compiling the assets failed: ' . $result->error);
            self::assertNotSame([], glob($directory . '/alpha/styles-*.css') ?: [], 'The style sheet of the module was not compiled.');
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    /** The candidate with alpha as a copied folder that has a style sheet. */
    private static function withStyles(): ModuleState
    {
        $folder = self::dataDir() . '/modules/alpha';
        $filesystem = new Filesystem();
        $source = (string) realpath($folder);
        $filesystem->remove($folder);
        $filesystem->mirror($source, $folder);
        $filesystem->dumpFile($folder . '/assets/styles.css', ".alpha-run { color: #123456; }\n");
        $state = (new ModuleState())->with(self::entry('alpha', false));
        self::writeState($state);

        return $state->with(self::entry('alpha'));
    }

    /** What the front controller does with /system/modules/run/{token}. */
    private static function request(string $token): PlainResponse
    {
        $url = $_SERVER['DATABASE_URL'] ?? '';

        return ModuleRunRequest::handle(dirname(__DIR__, 2), ['DATABASE_URL' => is_string($url) ? $url : ''], $token);
    }

    private static function runDir(): string
    {
        return self::dataDir() . '/run';
    }

    /** @return array<mixed> */
    private static function runFile(string $token): array
    {
        $run = json_decode((string) file_get_contents(self::runDir() . '/' . $token . '.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($run);

        return $run;
    }

    /** @param callable(array<mixed>): array<mixed> $change */
    private static function changeRun(string $token, callable $change): void
    {
        file_put_contents(self::runDir() . '/' . $token . '.json', json_encode($change(self::runFile($token)), JSON_THROW_ON_ERROR));
    }
}
