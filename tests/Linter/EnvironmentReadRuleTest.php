<?php

namespace Vereinshafen\Core\Tests\Linter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Tests\Support\PhpStanRun;

/**
 * A read of an environment variable past the one list of settings, planted in a core class and in a class
 * of a core module, is reported by the linter of the build with vereinshafen.environmentRead.
 */
final class EnvironmentReadRuleTest extends TestCase
{
    private const string IDENTIFIER = 'vereinshafen.environmentRead';

    private const array FILES = [
        'src/GetenvRead.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            final class GetenvRead
            {
                public function value(): string|false
                {
                    return getenv('PLANTED_SETTING'); // planted
                }
            }
            PHP,
        'core-modules/members/src/ServerRead.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Members\Planted;

            final class ServerRead
            {
                public function value(): mixed
                {
                    return $_SERVER['PLANTED_SETTING'] ?? null; // planted
                }
            }
            PHP,
        'src/EnvRead.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            final class EnvRead
            {
                public function value(): mixed
                {
                    return $_ENV['PLANTED_SETTING']; // planted
                }
            }
            PHP,
    ];

    private static ?PhpStanRun $run = null;

    public static function tearDownAfterClass(): void
    {
        self::$run = null;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function plantedReads(): iterable
    {
        yield "getenv('X') in a core class" => ['src/GetenvRead.php'];
        yield "\$_SERVER['X'] ?? null in a class of a core module" => ['core-modules/members/src/ServerRead.php'];
        yield "\$_ENV['X'] in a core class" => ['src/EnvRead.php'];
    }

    #[Test]
    #[DataProvider('plantedReads')]
    public function SEC_18_PlantedRead(string $file): void
    {
        $run = self::$run ??= PhpStanRun::over(self::FILES);

        self::assertSame(
            PhpStanRun::linesMarked(self::FILES[$file]),
            $run->linesWith(self::IDENTIFIER, $file),
            sprintf('The linter reports the planted read in %s; its errors: %s', $file, json_encode($run->errorsIn($file)))
        );
    }
}
