<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Clock\ClockInterface;

/** The exact counter (start of the period, count) under an internal setting, changed by compare-and-swap. */
final class MailQuota
{
    private const string KEY = 'mail.quota';
    private const int TRIES = 20;

    public function __construct(private readonly Connection $connection, private readonly ClockInterface $clock)
    {
    }

    /** @return int|null the start of the period the place belongs to; null: none is free */
    // @phpstan-ignore vereinshafen.unaskedWrite (a part of sending a mail)
    public function take(MailLimit $limit): ?int
    {
        for ($try = 0; $try < self::TRIES; ++$try) {
            $now = $this->clock->now()->getTimestamp();
            $stored = $this->read();
            [$start, $count] = $stored ?? [$now, 0];
            // The period starts with a mail the server took: with every place given back, a new one begins.
            if ($count === 0 || $now >= $start + $limit->period->seconds()) {
                [$start, $count] = [$now, 0];
            }
            if ($count >= $limit->count) {
                return null;
            }
            if ($this->swap($stored, [$start, $count + 1])) {
                return $start;
            }
        }

        return null;
    }

    /** Only to the period it was taken from. */
    // @phpstan-ignore vereinshafen.unaskedWrite (a part of sending a mail)
    public function give(int $start): void
    {
        for ($try = 0; $try < self::TRIES; ++$try) {
            $stored = $this->read();
            if ($stored === null || $stored[0] !== $start) {
                return;
            }
            if ($this->swap($stored, [$start, $stored[1] - 1])) {
                return;
            }
        }
    }

    /** @return int|null seconds until a place is free again; null: one is free now */
    public function waitSeconds(MailLimit $limit): ?int
    {
        $now = $this->clock->now()->getTimestamp();
        $stored = $this->read();
        if ($stored === null || $now >= $stored[0] + $limit->period->seconds() || $stored[1] < $limit->count) {
            return null;
        }

        return $stored[0] + $limit->period->seconds() - $now;
    }

    /** @return array{int, int}|null */
    private function read(): ?array
    {
        $json = $this->connection->fetchOne('SELECT value FROM core__setting WHERE name = ?', [self::KEY]);
        if ($json === false) {
            return null;
        }
        $data = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);

        return [(int) $data['start'], (int) $data['count']];
    }

    /**
     * @param array{int, int}|null $expected
     * @param array{int, int}      $new
     */
    private function swap(?array $expected, array $new): bool
    {
        $json = json_encode(['start' => $new[0], 'count' => $new[1]], JSON_THROW_ON_ERROR);
        if ($expected === null) {
            try {
                $this->connection->insert('core__setting', ['name' => self::KEY, 'value' => $json, 'secret' => 0]);
            } catch (UniqueConstraintViolationException) {
                return false;
            }

            return true;
        }
        $old = json_encode(['start' => $expected[0], 'count' => $expected[1]], JSON_THROW_ON_ERROR);

        // The new value always differs from the old one, so a count of changed rows is exact on every platform (E49).
        return $this->connection->executeStatement('UPDATE core__setting SET value = ? WHERE name = ? AND value = ?', [$json, self::KEY, $old]) === 1;
    }
}
