<?php

namespace Vereinshafen\Core\SecondFactor;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Types\Types;
use LogicException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Security keys and passkeys (WebAuthn, webauthn-lib) on the database alone (DBAL), so the update page can
 * use it without the kernel. A key is a row of core__second_factor with kind KIND and label = its name;
 * `data` is the serialized CredentialRecord, rewritten from the record the check returns after every login
 * (compare-and-swap on the old data). Every ceremony allows only the origin of APP_URL, and every method
 * refuses while the relying party is not available (APP_URL is not https), whatever the browser sent.
 */
final class SecurityKeys
{
    public const string KIND = 'webauthn';

    private const int TIMEOUT = 60000;

    private readonly SerializerInterface $serializer;

    public function __construct(
        private readonly Connection $connection,
        private readonly RelyingParty $relyingParty,
        private readonly ClockInterface $clock,
    ) {
        $this->serializer = (new WebauthnSerializerFactory(
            AttestationStatementSupportManager::create([NoneAttestationStatementSupport::create()])
        ))->create();
    }

    public function available(): bool
    {
        return $this->relyingParty->available();
    }

    /** 32 random bytes; the caller keeps them until the check. */
    public static function newChallenge(): string
    {
        return random_bytes(32);
    }

    /** False also while the tables do not exist yet (update page before the migration). */
    public function hasKeys(string $principal): bool
    {
        try {
            return (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM core__second_factor WHERE principal = ? AND kind = ?',
                [$principal, self::KIND],
            ) > 0;
        } catch (DbalException) {
            return false;
        }
    }

    /**
     * Creation options as JSON for PublicKeyCredential.parseCreationOptionsFromJSON, the account's keys
     * in excludeCredentials.
     *
     * @throws LogicException when not available()
     */
    public function creationOptions(string $principal, string $userName, string $displayName, string $challenge): string
    {
        if (!$this->available()) {
            throw new LogicException('Security keys need an https:// APP_URL.');
        }
        $json = $this->serializer->serialize(
            $this->creation($principal, $userName, $displayName, $challenge),
            'json',
            [AbstractObjectNormalizer::SKIP_NULL_VALUES => true, JsonEncode::OPTIONS => JSON_THROW_ON_ERROR],
        );

        return $json;
    }

    /** The browser's toJSON() of create(); the CredentialRecord JSON to store, null when refused. */
    public function verifyRegistration(string $principal, string $userName, string $displayName, string $challenge, string $responseJson): ?string
    {
        if (!$this->available()) {
            return null;
        }
        try {
            $credential = $this->serializer->deserialize($responseJson, PublicKeyCredential::class, 'json');
            $response = $credential->response;
            if (!$response instanceof AuthenticatorAttestationResponse) {
                return null;
            }
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies()->creationCeremony())
                ->check($response, $this->creation($principal, $userName, $displayName, $challenge), $this->relyingParty->id());

            return $this->recordJson($record);
        } catch (Throwable) {
            return null;
        }
    }

    /** Request options JSON (allowCredentials = the account's keys); null when not available or no key. */
    public function requestOptions(string $principal): ?string
    {
        if (!$this->available()) {
            return null;
        }
        $descriptors = array_map(
            static fn(CredentialRecord $record): PublicKeyCredentialDescriptor => $record->getPublicKeyCredentialDescriptor(),
            array_column($this->records($principal), 1),
        );
        if ($descriptors === []) {
            return null;
        }
        $options = PublicKeyCredentialRequestOptions::create(
            self::newChallenge(),
            $this->relyingParty->id(),
            allowCredentials: $descriptors,
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            timeout: self::TIMEOUT,
        );

        return $this->serializer->serialize(
            $options,
            'json',
            [AbstractObjectNormalizer::SKIP_NULL_VALUES => true, JsonEncode::OPTIONS => JSON_THROW_ON_ERROR],
        );
    }

    /** The browser's toJSON() of get() against the account's keys; on success the record is rewritten. */
    // @phpstan-ignore vereinshafen.unaskedWrite (part of the login itself, which has no actor yet)
    public function checkAssertion(string $principal, string $requestOptionsJson, string $responseJson): bool
    {
        if (!$this->available()) {
            return false;
        }
        try {
            $credential = $this->serializer->deserialize($responseJson, PublicKeyCredential::class, 'json');
            $response = $credential->response;
            if (!$response instanceof AuthenticatorAssertionResponse) {
                return false;
            }
            $options = $this->serializer->deserialize($requestOptionsJson, PublicKeyCredentialRequestOptions::class, 'json');
            foreach ($this->records($principal) as [$row, $record]) {
                if (!hash_equals($record->publicKeyCredentialId, $credential->rawId)) {
                    continue;
                }
                $checked = AuthenticatorAssertionResponseValidator::create($this->ceremonies()->requestCeremony())
                    ->check($record, $response, $options, $this->relyingParty->id(), $principal);

                return $this->connection->executeStatement(
                    'UPDATE core__second_factor SET data = ?, last_used_at = ? WHERE id = ? AND data = ?',
                    [
                        $this->recordJson($checked),
                        DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC')),
                        $row['id'],
                        (string) $row['data'],
                    ],
                    [Types::STRING, Types::DATETIME_IMMUTABLE, Types::INTEGER, Types::STRING],
                ) === 1;
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    private function creation(string $principal, string $userName, string $displayName, string $challenge): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('', $this->relyingParty->id()),
            PublicKeyCredentialUserEntity::create($userName, $principal, $displayName),
            $challenge,
            pubKeyCredParams: [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_DISCOURAGED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: array_map(
                static fn(CredentialRecord $record): PublicKeyCredentialDescriptor => $record->getPublicKeyCredentialDescriptor(),
                array_column($this->records($principal), 1),
            ),
            timeout: self::TIMEOUT,
        );
    }

    private function ceremonies(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins([$this->relyingParty->origin()]);

        return $factory;
    }

    /** @return list<array{array<string, mixed>, CredentialRecord}> the rows and records of the principal's keys; an unreadable row is left out */
    private function records(string $principal): array
    {
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, data FROM core__second_factor WHERE principal = ? AND kind = ? ORDER BY id',
                [$principal, self::KIND],
            );
        } catch (DbalException) {
            return [];
        }
        $records = [];
        foreach ($rows as $row) {
            try {
                $records[] = [$row, $this->serializer->deserialize((string) $row['data'], CredentialRecord::class, 'json')];
            } catch (Throwable) {
            }
        }

        return $records;
    }

    private function recordJson(CredentialRecord $record): string
    {
        return $this->serializer->serialize($record, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true, JsonEncode::OPTIONS => JSON_THROW_ON_ERROR]);
    }
}
