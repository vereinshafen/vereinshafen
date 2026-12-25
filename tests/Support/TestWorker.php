<?php

namespace Vereinshafen\Core\Tests\Support;

use ParaTest\ParaTestCommand;

/** The two kinds of process of a ParaTest run. A serial run is neither. */
final class TestWorker
{
    /** ParaTest's main process only collects the tests; its workers run them. */
    public static function isMainProcess(): bool
    {
        return getenv('PARATEST') === false && class_exists(ParaTestCommand::class, false);
    }

    /** ParaTest sets TEST_TOKEN to the number; TestDatabase::scope() has turned it into "_wt_<worktree>_p<n>" by then. */
    public static function number(): ?string
    {
        $token = getenv('TEST_TOKEN');
        if (getenv('PARATEST') === false || !is_string($token) || preg_match('~(?:^|_p)(\d+)$~', $token, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    /** Cache, share and data folders of the worker, so that workers do not delete each other's files. */
    public static function useOwnFolders(): void
    {
        $number = self::number();
        if ($number === null) {
            return;
        }

        $folders = ['APP_CACHE_DIR' => 'var/cache/p', 'APP_SHARE_DIR' => 'var/share/p', 'VEREINSHAFEN_DATA_DIR' => 'var/data-test-p'];
        foreach ($folders as $name => $prefix) {
            TestEnvironment::set($name, $prefix . $number);
        }
        TestEnvironment::keepOutOfDotenv(...array_keys($folders));
    }
}
