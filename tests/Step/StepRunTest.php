<?php

namespace Vereinshafen\Core\Tests\Step;

use ArrayObject;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Throwable;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Step\StepStatus;

final class StepRunTest extends KernelTestCase
{
    private string $runDir;
    private string $name;

    protected function setUp(): void
    {
        $this->runDir = sys_get_temp_dir() . '/vereinshafen-run-' . bin2hex(random_bytes(6));
        mkdir($this->runDir);
        $this->name = 'test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->runDir);
        parent::tearDown();
    }

    /**
     * Each request: the call of work() it must make ([step, data] or null for none), what that call
     * gives back (data, null for done, or an exception), and the progress it must report.
     *
     * @return iterable<string, array{list<string>, list<array{array{string, array<string, mixed>|null}|null, array<string, mixed>|Throwable|null, string, int, string|null, string|null}>}>
     */
    public static function runs(): iterable
    {
        yield 'interrupted' => [['a', 'b'], [
            [['a', null], ['offset' => 10], 'working', 0, null, null],
            // The next request knows nothing but the saved state and goes on with the data of the step.
            [['a', ['offset' => 10]], ['offset' => 20], 'working', 0, null, null],
            [['a', ['offset' => 20]], null, 'working', 1, null, null],
            [['b', null], null, 'done', 2, null, null],
        ]];
        yield 'failed' => [['a', 'b', 'c'], [
            [['a', null], null, 'working', 1, null, null],
            [['b', null], new RuntimeException('Disk full'), 'failed', 1, 'b', 'Disk full'],
            [['b', null], new RuntimeException('Disk still full'), 'failed', 1, 'b', 'Disk still full'],
            [['b', null], null, 'working', 2, null, null],
            [['c', null], null, 'done', 3, null, null],
        ]];
        yield 'finished' => [['a'], [
            [['a', null], null, 'done', 1, null, null],
            [null, null, 'done', 1, null, null],
            [null, null, 'done', 1, null, null],
        ]];
    }

    /**
     * @param list<string>                                                                                                                           $steps
     * @param list<array{array{string, array<string, mixed>|null}|null, array<string, mixed>|Throwable|null, string, int, string|null, string|null}> $requests
     */
    #[Test]
    #[DataProvider('runs')]
    public function HOST_01_ContinuesAtItsStep(array $steps, array $requests): void
    {
        $locks = $this->locks();
        foreach ($requests as $i => [$call, $result, $status, $done, $step, $error]) {
            // Every request builds its run and its steps anew, as a new PHP request does.
            $calls = new ArrayObject();
            $work = self::steps($steps, $result, $calls);
            $progress = (new StepRun($this->name, $this->runDir, $locks))->advance($work);

            $label = sprintf('request %d', $i + 1);
            $status = StepStatus::from($status);
            self::assertSame($call === null ? [] : [$call], $calls->getArrayCopy(), $label . ': the calls of work()');
            self::assertSame($status, $progress->status, $label);
            self::assertSame($done, $progress->done, $label);
            self::assertSame(count($steps), $progress->total, $label);
            if ($status === StepStatus::Failed) {
                self::assertSame($step, $progress->step, $label);
                self::assertSame($error, $progress->error, $label);
            }
        }
    }

    #[Test]
    public function HOST_01_OneRequestAtATime(): void
    {
        $locks = $this->locks();
        // Another request holds the lease of the run, with a short TTL.
        $other = $locks->createLock('vereinshafen-run-' . $this->name, 1, false);
        self::assertTrue($other->acquire(false));

        $calls = new ArrayObject();
        $work = self::steps(['a', 'b'], null, $calls);
        $progress = (new StepRun($this->name, $this->runDir, $locks))->advance($work);
        self::assertSame(StepStatus::Busy, $progress->status);
        self::assertSame([], $calls->getArrayCopy(), 'A busy call works on nothing.');

        // The other request never releases its lease; once it has expired the next call continues.
        $deadline = microtime(true) + 5.0;
        do {
            $calls = new ArrayObject();
            $work = self::steps(['a', 'b'], null, $calls);
            $progress = (new StepRun($this->name, $this->runDir, $locks, 1))->advance($work);
            if ($progress->status !== StepStatus::Busy) {
                break;
            }
            self::assertSame([], $calls->getArrayCopy(), 'A busy call works on nothing.');
            usleep(100_000);
        } while (microtime(true) < $deadline);

        self::assertSame(StepStatus::Working, $progress->status, 'The run did not continue after the lease expired.');
        self::assertSame([['a', null]], $calls->getArrayCopy());
        self::assertSame(1, $progress->done);
    }

    private function locks(): LockFactory
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return new LockFactory(new DoctrineDbalStore($connection, ['db_table' => 'core__lock']));
    }

    /**
     * Steps that record their calls in $calls and give back $result from every call.
     *
     * @param list<string>                                               $names
     * @param array<string, mixed>|Throwable|null                        $result
     * @param ArrayObject<int, array{string, array<string, mixed>|null}> $calls
     */
    private static function steps(array $names, array|Throwable|null $result, ArrayObject $calls): StepsInterface
    {
        return new class($names, $result, $calls) implements StepsInterface {
            /**
             * @param list<string>                                               $names
             * @param array<string, mixed>|Throwable|null                        $result
             * @param ArrayObject<int, array{string, array<string, mixed>|null}> $calls
             */
            public function __construct(private readonly array $names, private readonly array|Throwable|null $result, private readonly ArrayObject $calls)
            {
            }

            /** @return list<string> */
            public function steps(): array
            {
                return $this->names;
            }

            /**
             * @param array<string, mixed>|null $data
             *
             * @return array<string, mixed>|null
             */
            public function work(string $step, ?array $data): ?array
            {
                $this->calls->append([$step, $data]);
                if ($this->result instanceof Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        };
    }
}
