<?php

namespace Vereinshafen\Core\Module;

use Closure;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Step\StepStatus;

/**
 * The program bin/module-takeover. Without an argument it loops: every step runs as "<script> step" in a child,
 * so each step has a fresh PHP and one kernel. With "step" it advances the run by one step and prints the status.
 */
final class ModuleTakeOverMain
{
    private const int LOOP_SECONDS = 1800;
    private const int STEP_SECONDS = 120;
    private const int BUSY_TRIES = 120;

    /**
     * @param list<string>                                  $arguments
     * @param Closure(array<string, mixed>): ModuleTakeOver $make      the run for the values of the environment
     */
    public static function run(string $projectDir, string $script, array $arguments, Closure $make): int
    {
        // The parent passes APP_ENV, APP_DEBUG, the data directory and DATABASE_URL; what it does not pass comes from the files.
        if (is_file($projectDir . '/.env') || is_file($projectDir . '/.env.local.php')) {
            (new Dotenv())->bootEnv($projectDir . '/.env');
        }
        $config = FrontDoor::takeOverConfig($projectDir, $_SERVER + $_ENV);

        if (($arguments[0] ?? '') === 'step') {
            echo $make($config)->advance()->status->value;

            return 0;
        }

        $php = (new PhpExecutableFinder())->find();
        $configured = $_SERVER['VEREINSHAFEN_DATA_DIR'] ?? '';
        $dataDir = DataDirectory::resolve(is_string($configured) ? $configured : '', $projectDir);
        $deadline = time() + self::LOOP_SECONDS;
        $busy = 0;
        while ($php !== false && time() < $deadline) {
            $process = new Process([$php, $script, 'step'], $projectDir, null, null, self::STEP_SECONDS);
            try {
                $process->run();
            } catch (Throwable) {
                return 1;
            }
            $status = $process->isSuccessful() ? StepStatus::tryFrom(trim($process->getOutput())) : null;
            if ($status === StepStatus::Working) {
                continue;
            }
            if ($status === StepStatus::Busy && ++$busy < self::BUSY_TRIES) {
                sleep(1);
                continue;
            }
            // Done: a module appended while the run went on is next.
            if ($status === StepStatus::Done && ModuleHold::queued($dataDir) !== []) {
                continue;
            }

            return $status === StepStatus::Done ? 0 : 1;
        }

        return 1;
    }
}
