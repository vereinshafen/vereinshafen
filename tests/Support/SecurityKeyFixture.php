<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use OpenSSLAsymmetricKey;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * A security key of the tests (WebAuthn, ES256): a key pair made by openssl and a random
 * credential id, from which it builds what a browser sends after create() and get() in the
 * shape of toJSON() ("none" attestation, assertions with a chosen counter and flags), and
 * the stored credential record. Also switches the installation to HTTPS for a kernel booted
 * afterwards (useAppUrl() before the boot, restoreAppUrl() after the test) and stores a key
 * directly in core__second_factor. Pass the test container (self::getContainer() or
 * $client->getContainer()).
 */
final class SecurityKeyFixture
{
    public const string HOST = 'vereinshafen.test';
    public const string APP_URL = 'https://' . self::HOST;
    public const string ORIGIN = 'https://' . self::HOST;
    /** Server parameters of a request over HTTPS to APP_URL, for $client->request(..., server: ...). */
    public const array HTTPS = ['HTTPS' => 'on', 'HTTP_HOST' => self::HOST];
    public const string KIND = 'webauthn';
    public const string LABEL = 'Sicherheitsschlüssel';

    public const int USER_PRESENT = 0x01;
    public const int USER_VERIFIED = 0x04;
    public const int BACKUP_ELIGIBLE = 0x08;
    public const int BACKUP_STATE = 0x10;
    /** A security key on the key ring: present and verified, not synced. */
    public const int SECURITY_KEY = self::USER_PRESENT | self::USER_VERIFIED;
    /** A passkey synced between devices: backup eligible and backed up. */
    public const int SYNCED_PASSKEY = self::SECURITY_KEY | self::BACKUP_ELIGIBLE | self::BACKUP_STATE;

    private const int ATTESTED_DATA = 0x40;

    /** @var array<string, array{bool, mixed}> the values of APP_URL before useAppUrl(), by superglobal */
    private static array $saved = [];

    private function __construct(
        private readonly OpenSSLAsymmetricKey $privateKey,
        private readonly string $credentialId,
        private readonly string $x,
        private readonly string $y,
    ) {
    }

    /** A new key with its own key pair and credential id. */
    public static function create(): self
    {
        $key = self::newKeyPair();
        $details = openssl_pkey_get_details($key);
        assert(is_array($details) && isset($details['ec']['x'], $details['ec']['y']), 'openssl made no EC key.');

        return new self(
            $key,
            random_bytes(16),
            str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT),
            str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT),
        );
    }

    /**
     * Sets APP_URL for a kernel booted afterwards; restoreAppUrl() puts the old value back.
     * Requests then go with the server parameters self::HTTPS.
     */
    public static function useAppUrl(string $url = self::APP_URL): void
    {
        if (self::$saved === []) {
            self::$saved = [
                'server' => [array_key_exists('APP_URL', $_SERVER), $_SERVER['APP_URL'] ?? null],
                'env' => [array_key_exists('APP_URL', $_ENV), $_ENV['APP_URL'] ?? null],
            ];
        }
        $_SERVER['APP_URL'] = $url;
        $_ENV['APP_URL'] = $url;
    }

    /** Puts back the APP_URL from before useAppUrl(); nothing when it was not called. */
    public static function restoreAppUrl(): void
    {
        if (self::$saved === []) {
            return;
        }
        [$inServer, $server] = self::$saved['server'];
        [$inEnv, $env] = self::$saved['env'];
        if ($inServer) {
            $_SERVER['APP_URL'] = $server;
        } else {
            unset($_SERVER['APP_URL']);
        }
        if ($inEnv) {
            $_ENV['APP_URL'] = $env;
        } else {
            unset($_ENV['APP_URL']);
        }
        self::$saved = [];
    }

    /** The credential id, base64url as in the options and the browser's JSON. */
    public function id(): string
    {
        return self::base64Url($this->credentialId);
    }

    /**
     * What the browser sends after create() with this key: toJSON() of the credential,
     * "none" attestation.
     *
     * @param string $challenge the raw bytes of the challenge
     */
    public function registration(string $challenge, string $origin = self::ORIGIN, string $rpId = self::HOST, int $flags = self::SECURITY_KEY, int $counter = 0): string
    {
        $authenticatorData = hash('sha256', $rpId, true) . chr(($flags | self::ATTESTED_DATA) & 0xFF) . pack('N', $counter)
            . str_repeat("\0", 16) . pack('n', strlen($this->credentialId)) . $this->credentialId . $this->coseKey();
        $attestationObject = "\xA3" . self::text('fmt') . self::text('none') . self::text('attStmt') . "\xA0"
            . self::text('authData') . self::bytes($authenticatorData);

        return self::json([
            'id' => $this->id(),
            'rawId' => $this->id(),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::base64Url(self::clientData('webauthn.create', $challenge, $origin)),
                'attestationObject' => self::base64Url($attestationObject),
                'transports' => ['usb'],
            ],
            'clientExtensionResults' => new stdClass(),
            'authenticatorAttachment' => 'cross-platform',
        ]);
    }

    /**
     * registration() for the creation options JSON the application made: their challenge and rp id.
     *
     * @param string|null $origin null: self::ORIGIN
     */
    public function registrationFor(string $creationOptionsJson, ?string $origin = null, int $flags = self::SECURITY_KEY, int $counter = 0): string
    {
        $options = self::decode($creationOptionsJson);
        assert(is_array($options['rp'] ?? null) && is_string($options['rp']['id'] ?? null), 'The creation options carry no rp id.');

        return $this->registration(self::challengeOf($options), $origin ?? self::ORIGIN, $options['rp']['id'], $flags, $counter);
    }

    /**
     * What the browser sends after get() with this key: toJSON() of the credential.
     *
     * @param string      $challenge      the raw bytes of the challenge
     * @param string|null $userHandle     null: none, as a security key without a resident credential sends
     * @param bool        $rightSignature false: signed by another key pair
     */
    public function assertion(
        string $challenge,
        string $origin = self::ORIGIN,
        string $rpId = self::HOST,
        int $flags = self::SECURITY_KEY,
        int $counter = 0,
        bool $rightSignature = true,
        ?string $userHandle = null,
    ): string {
        $authenticatorData = hash('sha256', $rpId, true) . chr($flags & 0xFF) . pack('N', $counter);
        $clientData = self::clientData('webauthn.get', $challenge, $origin);
        $signature = '';
        $signed = openssl_sign($authenticatorData . hash('sha256', $clientData, true), $signature, $rightSignature ? $this->privateKey : self::newKeyPair(), OPENSSL_ALGO_SHA256);
        assert($signed && is_string($signature), 'openssl could not sign.');

        $response = [
            'clientDataJSON' => self::base64Url($clientData),
            'authenticatorData' => self::base64Url($authenticatorData),
            'signature' => self::base64Url($signature),
        ];
        if ($userHandle !== null) {
            $response['userHandle'] = self::base64Url($userHandle);
        }

        return self::json([
            'id' => $this->id(),
            'rawId' => $this->id(),
            'type' => 'public-key',
            'response' => $response,
            'clientExtensionResults' => new stdClass(),
            'authenticatorAttachment' => 'cross-platform',
        ]);
    }

    /**
     * assertion() for the request options JSON the application made: their challenge and rp id.
     *
     * @param string|null $origin null: self::ORIGIN
     */
    public function assertionFor(string $requestOptionsJson, ?string $origin = null, int $flags = self::SECURITY_KEY, int $counter = 0, bool $rightSignature = true, ?string $userHandle = null): string
    {
        $options = self::decode($requestOptionsJson);
        assert(is_string($options['rpId'] ?? null), 'The request options carry no rpId.');

        return $this->assertion(self::challengeOf($options), $origin ?? self::ORIGIN, $options['rpId'], $flags, $counter, $rightSignature, $userHandle);
    }

    /** The credential record of this key for the principal as the application stores it (serialized CredentialRecord). */
    public function record(string $principal, int $counter = 0, int $flags = self::SECURITY_KEY): string
    {
        return self::json([
            'publicKeyCredentialId' => $this->id(),
            'type' => 'public-key',
            'transports' => ['usb'],
            'attestationType' => 'none',
            'trustPath' => [],
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'credentialPublicKey' => self::base64Url($this->coseKey()),
            'userHandle' => self::base64Url($principal),
            'counter' => $counter,
            'backupEligible' => ($flags & self::BACKUP_ELIGIBLE) !== 0,
            'backupStatus' => ($flags & self::BACKUP_STATE) !== 0,
            'uvInitialized' => ($flags & self::USER_VERIFIED) !== 0,
        ]);
    }

    /** Stores this key for the principal directly in the table and returns the id of its row. */
    public function store(ContainerInterface $container, string $principal, string $label = self::LABEL, int $counter = 0, int $flags = self::SECURITY_KEY): int
    {
        return self::storeRecord(self::connection($container), $principal, $this->record($principal, $counter, $flags), $label);
    }

    /** Stores a credential record as a key of the principal and returns the id of its row. */
    public static function storeRecord(Connection $connection, string $principal, string $recordJson, string $label = self::LABEL): int
    {
        $connection->insert('core__second_factor', [
            'principal' => $principal,
            'kind' => self::KIND,
            'label' => $label,
            'data' => $recordJson,
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            'last_used_at' => null,
        ], ['created_at' => Types::DATETIME_IMMUTABLE, 'last_used_at' => Types::DATETIME_IMMUTABLE]);

        return (int) $connection->lastInsertId();
    }

    /** @return list<string> the stored records of the principal's keys, oldest first */
    public static function records(Connection $connection, string $principal): array
    {
        return array_map(strval(...), $connection->fetchFirstColumn(
            'SELECT data FROM core__second_factor WHERE principal = ? AND kind = ? ORDER BY id',
            [$principal, self::KIND],
        ));
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function fromBase64Url(string $text): string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);
        assert(is_string($bytes), sprintf('"%s" is no base64url.', $text));

        return $bytes;
    }

    private static function newKeyPair(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        assert($key instanceof OpenSSLAsymmetricKey, 'openssl made no key pair.');

        return $key;
    }

    /** The public key as COSE key (EC2, ES256, P-256). */
    private function coseKey(): string
    {
        return "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . $this->x . "\x22\x58\x20" . $this->y;
    }

    private static function clientData(string $type, string $challenge, string $origin): string
    {
        return self::json(['type' => $type, 'challenge' => self::base64Url($challenge), 'origin' => $origin, 'crossOrigin' => false]);
    }

    /** @param array<mixed> $options */
    private static function challengeOf(array $options): string
    {
        assert(is_string($options['challenge'] ?? null), 'The options carry no challenge.');

        return self::fromBase64Url($options['challenge']);
    }

    /** @return array<mixed> */
    private static function decode(string $json): array
    {
        $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($value), 'The options are no JSON object.');

        return $value;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** A CBOR text string shorter than 24 bytes. */
    private static function text(string $text): string
    {
        return chr((0x60 | strlen($text)) & 0xFF) . $text;
    }

    /** A CBOR byte string. */
    private static function bytes(string $bytes): string
    {
        $length = strlen($bytes);

        return match (true) {
            $length < 24 => chr(0x40 | $length),
            $length < 0x100 => "\x58" . chr($length),
            default => "\x59" . pack('n', $length),
        } . $bytes;
    }

    private static function connection(ContainerInterface $container): Connection
    {
        $entityManager = $container->get(EntityManagerInterface::class);
        assert($entityManager instanceof EntityManagerInterface);

        return $entityManager->getConnection();
    }
}
