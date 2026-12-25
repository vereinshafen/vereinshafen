<?php

namespace Vereinshafen\Core\Tests\Linter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Tests\Support\PhpStanRun;

/**
 * A public method of a core service that reaches a write without asking who acts, planted in files the linter
 * of the build reads as product code, is reported with vereinshafen.unaskedWrite at the line of its name;
 * a method that asks, only reads or carries its reason is not, and neither is a class of a core module yet.
 */
final class UnaskedWriteRuleTest extends TestCase
{
    private const string IDENTIFIER = 'vereinshafen.unaskedWrite';

    private const array FILES = [
        'src/Planted/HelperWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\DBAL\Connection;

            final class HelperWrite
            {
                public function __construct(private readonly Connection $connection)
                {
                }

                public function save(string $name): void // planted
                {
                    $this->store($name);
                }

                private function store(string $name): void
                {
                    $this->connection->insert('planted', ['name' => $name]);
                }
            }
            PHP,
        'src/Planted/TransactionWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\ORM\EntityManagerInterface;

            final class TransactionWrite
            {
                public function __construct(private readonly EntityManagerInterface $entityManager)
                {
                }

                public function save(object $entity): void // planted
                {
                    $this->entityManager->wrapInTransaction(function () use ($entity): void {
                        $this->entityManager->persist($entity);
                    });
                }
            }
            PHP,
        'src/Planted/StaticWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\DBAL\Connection;

            final class StaticWrite
            {
                public function clear(Connection $connection): void // planted
                {
                    self::raw($connection);
                }

                private static function raw(Connection $connection): void
                {
                    $connection->executeStatement('DELETE FROM planted');
                }
            }
            PHP,
        'src/Planted/PublicCallsPublic.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\ORM\EntityManagerInterface;
            use Vereinshafen\Core\Access\Actor;

            final class PublicCallsPublic
            {
                public function __construct(private readonly EntityManagerInterface $entityManager, private readonly Actor $actor)
                {
                }

                public function saveAll(): void // planted
                {
                    $this->flushNow();
                }

                public function flushNow(): void // planted
                {
                    $this->entityManager->flush();
                }

                public function saveAsked(): void
                {
                    $this->actor->require('core.planted');
                    $this->flushNow();
                }
            }
            PHP,
        'src/Planted/SettingsWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Vereinshafen\Core\Settings\Settings;

            final class SettingsWrite
            {
                public function __construct(private readonly Settings $settings)
                {
                }

                public function save(string $value): void // planted
                {
                    $this->settings->set('planted', $value);
                }
            }
            PHP,
        'src/Planted/StateFileWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Vereinshafen\Core\Module\ModuleStateFile;

            final class StateFileWrite
            {
                public function __construct(private readonly ModuleStateFile $stateFile)
                {
                }

                public function save(): void // planted
                {
                    $this->stateFile->write($this->stateFile->read());
                }
            }
            PHP,
        'src/Planted/AskedInHelper.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\DBAL\Connection;
            use Vereinshafen\Core\Access\Actor;

            final class AskedInHelper
            {
                public function __construct(private readonly Connection $connection, private readonly Actor $actor)
                {
                }

                public function save(string $name): void
                {
                    $this->ask();
                    $this->store($name);
                }

                private function ask(): void
                {
                    $this->actor->requireSystem();
                }

                private function store(string $name): void
                {
                    $this->connection->update('planted', ['name' => $name], ['id' => 1]);
                }
            }
            PHP,
        'src/Planted/RequireThenFlush.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\ORM\EntityManagerInterface;
            use Vereinshafen\Core\Access\Actor;

            final class RequireThenFlush
            {
                public function __construct(private readonly EntityManagerInterface $entityManager, private readonly Actor $actor)
                {
                }

                public function save(object $entity): void
                {
                    $this->actor->require('core.planted');
                    $this->entityManager->persist($entity);
                    $this->entityManager->flush();
                }
            }
            PHP,
        'src/Planted/OnlyReads.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\DBAL\Connection;

            final class OnlyReads
            {
                public function __construct(private readonly Connection $connection)
                {
                }

                public function names(): mixed
                {
                    return $this->connection->fetchFirstColumn('SELECT name FROM planted');
                }
            }
            PHP,
        'src/Planted/WriteWithReason.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Core\Planted;

            use Doctrine\DBAL\Connection;

            final class WriteWithReason
            {
                public function __construct(private readonly Connection $connection)
                {
                }

                // @phpstan-ignore vereinshafen.unaskedWrite (planted: a write that is part of the login itself)
                public function save(string $name): void
                {
                    $this->connection->insert('planted', ['name' => $name]);
                }
            }
            PHP,
        'core-modules/members/src/Planted/ModuleWrite.php' => <<<'PHP'
            <?php

            namespace Vereinshafen\Members\Planted;

            use Doctrine\DBAL\Connection;

            final class ModuleWrite
            {
                public function __construct(private readonly Connection $connection)
                {
                }

                public function save(string $name): void
                {
                    $this->connection->insert('planted', ['name' => $name]);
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
    public static function plantedMethods(): iterable
    {
        yield 'reported: a write in a private helper' => ['src/Planted/HelperWrite.php'];
        yield 'reported: a persist inside a wrapInTransaction closure' => ['src/Planted/TransactionWrite.php'];
        yield 'reported: a static helper reaching executeStatement' => ['src/Planted/StaticWrite.php'];
        yield 'reported: a public method calling another that writes' => ['src/Planted/PublicCallsPublic.php'];
        yield 'reported: Settings::set' => ['src/Planted/SettingsWrite.php'];
        yield 'reported: ModuleStateFile::write' => ['src/Planted/StateFileWrite.php'];
        yield 'not reported: Actor asked in one helper and the write in another' => ['src/Planted/AskedInHelper.php'];
        yield 'not reported: require() before flush()' => ['src/Planted/RequireThenFlush.php'];
        yield 'not reported: a read only' => ['src/Planted/OnlyReads.php'];
        yield 'not reported: a write with the reason at the method' => ['src/Planted/WriteWithReason.php'];
        yield 'not reported: a class of a core module' => ['core-modules/members/src/Planted/ModuleWrite.php'];
    }

    #[Test]
    #[DataProvider('plantedMethods')]
    public function SEC_29_Core(string $file): void
    {
        $run = self::$run ??= PhpStanRun::over(self::FILES);
        $errors = sprintf('its errors: %s', json_encode($run->errorsIn($file)));

        self::assertSame(
            PhpStanRun::linesMarked(self::FILES[$file]),
            $run->linesWith(self::IDENTIFIER, $file),
            sprintf('The linter reports exactly the marked public methods of %s; %s', $file, $errors)
        );
        self::assertSame(
            [],
            array_values(array_filter(
                $run->errorsIn($file),
                static fn(array $error): bool => str_starts_with((string) $error['identifier'], 'ignore.')
            )),
            sprintf('A reason at a method silences a finding of the rule and nothing else; %s', $errors)
        );
    }
}
