<?php

namespace Vereinshafen\Core\Install;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\FolderModuleSource;
use Vereinshafen\Core\Module\ModuleIntake;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Module\ModuleWork;
use Vereinshafen\Core\Step\StepProgress;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Version;

/** The steps "core", "modules", "migrate:<id>" per core module in the order they require each other, "check"; then installed.json. */
final class SchemaRun implements StepsInterface
{
    private readonly string $dataDir;
    private readonly string $environment;
    private readonly bool $debug;

    /** @var list<string>|null */
    private ?array $names = null;

    /** @param array<string, mixed> $config the values of .env.local.php */
    public function __construct(private readonly string $projectDir, private readonly array $config)
    {
        // The kernel reads its settings from the environment, which the runtime would have filled from .env.local.php.
        foreach ($config as $name => $value) {
            if (is_string($value) && !isset($_SERVER[$name]) && !isset($_ENV[$name])) {
                $_SERVER[$name] = $_ENV[$name] = $value;
            }
        }
        $configured = $_SERVER['VEREINSHAFEN_DATA_DIR'] ?? '';
        $this->dataDir = DataDirectory::resolve(is_string($configured) ? $configured : '', $projectDir);
        $this->environment = is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : 'prod';
        $this->debug = ($_SERVER['APP_DEBUG'] ?? '0') === '1';
    }

    /** @return list<string> */
    public function steps(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $described = [];
        foreach ((new FolderModuleSource($this->projectDir . '/core-modules', $this->dataDir . '/modules'))->packages() as $package) {
            if ($package->delivered) {
                $manifest = ModuleWork::describe($package->path);
                $described[$manifest['id']] = [...$manifest['requires'], ...$manifest['optional']];
            }
        }
        $ordered = [];
        $visit = static function (string $id) use (&$visit, &$ordered, $described): void {
            if (!isset($described[$id]) || in_array($id, $ordered, true)) {
                return;
            }
            $ordered[] = $id; // a cycle ends here; the start check reports it
            foreach ($described[$id] as $other) {
                $visit($other);
            }
            $ordered = [...array_diff($ordered, [$id]), $id];
        };
        foreach (array_keys($described) as $id) {
            $visit($id);
        }

        return $this->names = ['core', 'modules', ...array_map(static fn(string $id): string => 'migrate:' . $id, $ordered), 'check'];
    }

    public function work(string $step, ?array $data): ?array
    {
        TimeLimit::set(60);
        $file = new ModuleStateFile($this->dataDir . '/modules.json');
        switch (true) {
            case $step === 'core':
                $file->exclusive(fn() => ModuleWork::migrate($this->kernel(new ModuleState(), true), 'core'));
                break;
            case $step === 'modules':
                $kernel = $this->kernel(null, true);
                $kernel->boot();
                $intake = $kernel->getContainer()->get(ModuleIntake::class);
                assert($intake instanceof ModuleIntake);
                (new Filesystem())->mkdir($this->dataDir . '/modules');
                $file->exclusive(function () use ($file, $intake): void {
                    $lines = [];
                    $file->write($intake->takeAll($file->read(), $lines));
                });
                break;
            case str_starts_with($step, 'migrate:'):
                ModuleWork::migrate($this->kernel($file->read(), true), substr($step, 8));
                break;
            default:
                $state = $file->read();
                $kernel = $this->kernel($state, false);
                (new Filesystem())->remove($kernel->cacheDirFor($state));
                ModuleWork::check($kernel, $state);
        }

        return null;
    }

    /** Advances the run "setup" by one step and renders the progress page (refreshes itself) or redirects 303 to /setup when done. */
    public function handle(): PlainResponse
    {
        $connection = DatabaseAccess::connect(is_string($this->config['DATABASE_URL'] ?? null) ? $this->config['DATABASE_URL'] : '');
        $locks = new LockFactory(new DoctrineDbalStore($connection, ['db_table' => 'core__lock']));
        try {
            $progress = (new StepRun('setup', $this->dataDir . '/run', $locks))->advance($this);
        } finally {
            $connection->close();
        }
        if ($progress->status === StepStatus::Done) {
            (new InstalledVersion($this->dataDir))->write(Version::CURRENT);

            return new PlainResponse(303, ['Location' => '/setup'], '');
        }

        return $this->page($progress);
    }

    private function kernel(?ModuleState $state, bool $bare): Kernel
    {
        return new Kernel($this->environment, $this->debug, $state, $bare);
    }

    private function page(StepProgress $progress): PlainResponse
    {
        $texts = InstallPage::texts($this->projectDir);
        $stylesheet = InstallPage::stylesheet($this->projectDir);
        $failed = $progress->status === StepStatus::Failed;
        $position = strtr($texts['schema_step'], ['%n%' => (string) min($progress->done + 1, $progress->total), '%m%' => (string) $progress->total]);

        ob_start();
        require $this->projectDir . '/templates/install/schema.html.php';

        return new PlainResponse(200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'], (string) ob_get_clean());
    }
}
