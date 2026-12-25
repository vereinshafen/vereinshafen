<?php

namespace Vereinshafen\Core\SecondFactor;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;
use Vereinshafen\Core\Settings\SecretBox;
use Vereinshafen\Core\Settings\SecretUnreadableException;

/**
 * Checks codes on the database alone (DBAL), so the update page can use it without the kernel.
 * A TOTP factor's `data` is JSON {"secret": <SecretBox sealed Base32>, "step": <last accepted step|null>};
 * a code is accepted only for a step above the stored one, written with a compare-and-swap update.
 */
final class FactorCheck
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SecretBox $secretBox,
        private readonly ClockInterface $clock,
    ) {
    }

    /** False also while the tables do not exist yet (update page before the migration). */
    public function hasFactor(string $principal): bool
    {
        try {
            return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ?', [$principal]) > 0;
        } catch (DbalException) {
            return false;
        }
    }

    /** A TOTP code of one of the principal's factors; an unreadable secret never matches. */
    // @phpstan-ignore vereinshafen.unaskedWrite (part of the login itself, which has no actor yet)
    public function checkCode(string $principal, string $code): bool
    {
        $code = str_replace(' ', '', $code);
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, data FROM core__second_factor WHERE principal = ? AND kind = ? ORDER BY id',
            [$principal, 'totp'],
        );
        $now = $this->clock->now()->getTimestamp();
        foreach ($rows as $row) {
            $data = json_decode((string) $row['data'], true);
            if (!is_array($data) || !is_string($data['secret'] ?? null)) {
                continue;
            }
            try {
                $secret = $this->secretBox->open($data['secret']);
            } catch (SecretUnreadableException) {
                continue;
            }
            $step = Totp::matchStep($secret, $code, $now);
            $last = $data['step'] ?? null;
            if ($step === null || (is_int($last) && $step <= $last)) {
                continue;
            }
            $data['step'] = $step;
            $old = (string) $row['data'];
            $changed = $this->connection->executeStatement(
                'UPDATE core__second_factor SET data = ?, last_used_at = ? WHERE id = ? AND data = ?',
                [json_encode($data, JSON_THROW_ON_ERROR), $this->clock->now()->setTimezone(new DateTimeZone('UTC')), $row['id'], $old],
                [Types::STRING, Types::DATETIME_IMMUTABLE, Types::INTEGER, Types::STRING],
            );
            if ($changed === 1) {
                return true;
            }
        }

        return false;
    }

    /** An unused recovery code; marks it used (UPDATE ... WHERE used_at IS NULL, one row). */
    // @phpstan-ignore vereinshafen.unaskedWrite (part of the login itself, which has no actor yet)
    public function useRecoveryCode(string $principal, string $code): bool
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));

        return $this->connection->executeStatement(
            'UPDATE core__recovery_code SET used_at = ? WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM core__recovery_code WHERE principal = ? AND code_hash = ? AND used_at IS NULL) AS c)',
            [$now, $principal, RecoveryCodes::hash($code)],
            [Types::DATETIME_IMMUTABLE, Types::STRING, Types::STRING],
        ) === 1;
    }
}
