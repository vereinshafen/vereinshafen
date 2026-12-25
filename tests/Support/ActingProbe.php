<?php

namespace Vereinshafen\Core\Tests\Support;

/**
 * Reads what the fixture module "acting" recorded in the data directory: who
 * acted at each write to the database and at each event of the core it
 * listens to. One line each, "<kind> TAB <actor> TAB <table or event>", the
 * actor being the key of Actor::principal() or "nobody".
 *
 * Empty it with clear() right before the step under test: the test's own
 * setup writes are recorded too.
 */
final class ActingProbe
{
    public const string FILE = 'acting-probe.log';
    public const string WRITE = 'write';
    public const string EVENT = 'event';
    public const string NOBODY = 'nobody';

    /** The table a statement writes to, null when it does not write. */
    public static function writtenTable(string $sql): ?string
    {
        $pattern = '/^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|TRUNCATE(?:\s+TABLE)?|(?:CREATE|DROP|ALTER)\s+(?:TABLE|INDEX|SEQUENCE|VIEW)(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)\s+[`"]?([A-Za-z0-9_.]+)/i';

        return preg_match($pattern, $sql, $match) === 1 ? $match[1] : null;
    }

    public static function clear(string $dataDir): void
    {
        file_put_contents(self::file($dataDir), '');
    }

    /**
     * The writes since the last clear(), oldest first.
     *
     * @return list<array{actor: string, table: string}>
     */
    public static function writes(string $dataDir): array
    {
        return array_map(static fn(array $line): array => ['actor' => $line[1], 'table' => $line[2]], self::lines($dataDir, self::WRITE));
    }

    /**
     * Who acted at each write since the last clear(), oldest first; only those to the table when one is given.
     *
     * @return list<string>
     */
    public static function writers(string $dataDir, ?string $table = null): array
    {
        $writes = array_filter(self::writes($dataDir), static fn(array $write): bool => $table === null || $write['table'] === $table);

        return array_values(array_map(static fn(array $write): string => $write['actor'], $writes));
    }

    /**
     * Who acted at each time the event reached the module since the last clear(), oldest first.
     *
     * @param string $event the short class name, e.g. "MemberSaved"
     *
     * @return list<string>
     */
    public static function eventActors(string $dataDir, string $event): array
    {
        $lines = array_filter(self::lines($dataDir, self::EVENT), static fn(array $line): bool => $line[2] === $event);

        return array_values(array_map(static fn(array $line): string => $line[1], $lines));
    }

    /** @return list<array{string, string, string}> */
    private static function lines(string $dataDir, string $kind): array
    {
        clearstatcache();
        $file = self::file($dataDir);
        $lines = [];
        foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] : [] as $line) {
            $fields = explode("\t", $line, 3);
            if (count($fields) === 3 && $fields[0] === $kind) {
                $lines[] = [$fields[0], $fields[1], $fields[2]];
            }
        }

        return $lines;
    }

    private static function file(string $dataDir): string
    {
        return $dataDir . '/' . self::FILE;
    }
}
