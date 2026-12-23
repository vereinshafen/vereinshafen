<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Vereinshafen\Core\SecondFactor\RecoveryCodes;
use Vereinshafen\Core\Settings\SecretBox;

/**
 * Second factors of the tests: stores an authenticator app with a known secret
 * and recovery codes for a principal key ("admin", "member:<id>") directly in
 * the tables, and computes the code of the app for a time step as an
 * authenticator app does (RFC 6238: SHA1, 30 s, 6 digits). Pass the test
 * container (self::getContainer() or $client->getContainer()).
 */
final class SecondFactorFixture
{
    public const int PERIOD = 30;
    public const string LABEL = 'Authenticator-App';

    private const string BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const string RECOVERY_ALPHABET = 'abcdefghijklmnopqrstuvwxyz23456789';

    /**
     * Stores an authenticator app for the principal and returns its Base32 secret.
     *
     * @param string|null $secret    null: a new one
     * @param string|null $appSecret seal the secret with this APP_SECRET instead of the installation's,
     *                               so the installation cannot open it any more
     */
    public static function totp(ContainerInterface $container, string $principal, ?string $secret = null, ?string $appSecret = null): string
    {
        $secret ??= self::newSecret();
        $box = $appSecret === null ? $container->get(SecretBox::class) : new SecretBox($appSecret);
        assert($box instanceof SecretBox);

        self::connection($container)->insert('core__second_factor', [
            'principal' => $principal,
            'kind' => 'totp',
            'label' => self::LABEL,
            'data' => json_encode(['secret' => $box->seal($secret), 'step' => null], JSON_THROW_ON_ERROR),
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            'last_used_at' => null,
        ], ['created_at' => Types::DATETIME_IMMUTABLE, 'last_used_at' => Types::DATETIME_IMMUTABLE]);

        return $secret;
    }

    /** A new Base32 secret of 20 random bytes, as an authenticator app gets it. */
    public static function newSecret(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(static fn(string $chunk): string => self::BASE32[(int) bindec($chunk)], str_split($bits, 5)));
    }

    /** The time step of the unix time (now when null). */
    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /** The six digits the authenticator app shows for the secret in the time step. */
    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
            $value = strpos(self::BASE32, $char);
            assert($value !== false, 'The secret is no Base32.');
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(static fn(string $byte): string => chr((int) bindec($byte) & 0xFF), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));

        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** The code of the secret now. */
    public static function currentCode(string $secret): string
    {
        return self::code($secret, self::step());
    }

    /**
     * Stores new unused recovery codes for the principal and returns them as shown to the account
     * (four groups of four, lower case, with dashes).
     *
     * @return list<string>
     */
    public static function recoveryCodes(ContainerInterface $container, string $principal, int $count = 10): array
    {
        $codes = [];
        for ($i = 0; $i < $count; ++$i) {
            $codes[] = self::newRecoveryCode();
        }
        self::storeRecoveryCodes($container, $principal, $codes);

        return $codes;
    }

    /** @param list<string> $codes stored unused for the principal */
    public static function storeRecoveryCodes(ContainerInterface $container, string $principal, array $codes): void
    {
        $connection = self::connection($container);
        foreach ($codes as $code) {
            $connection->insert('core__recovery_code', ['principal' => $principal, 'code_hash' => RecoveryCodes::hash($code), 'used_at' => null], ['used_at' => Types::DATETIME_IMMUTABLE]);
        }
    }

    /** A recovery code in the shown form, e.g. "k7mp-2xqa-9fhd-tr3e". */
    public static function newRecoveryCode(): string
    {
        $characters = '';
        for ($i = 0; $i < 16; ++$i) {
            $characters .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
        }

        return implode('-', str_split($characters, 4));
    }

    /** The number of stored factors of the principal, of every kind. */
    public static function factorCount(ContainerInterface $container, string $principal): int
    {
        return (int) self::connection($container)->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ?', [$principal]);
    }

    /** The number of stored recovery codes of the principal, used or not. */
    public static function recoveryCodeCount(ContainerInterface $container, string $principal): int
    {
        return (int) self::connection($container)->fetchOne('SELECT COUNT(*) FROM core__recovery_code WHERE principal = ?', [$principal]);
    }

    /** The number of unused recovery codes of the principal. */
    public static function unusedRecoveryCodeCount(ContainerInterface $container, string $principal): int
    {
        return (int) self::connection($container)->fetchOne('SELECT COUNT(*) FROM core__recovery_code WHERE principal = ? AND used_at IS NULL', [$principal]);
    }

    private static function connection(ContainerInterface $container): Connection
    {
        $entityManager = $container->get(EntityManagerInterface::class);
        assert($entityManager instanceof EntityManagerInterface);

        return $entityManager->getConnection();
    }
}
