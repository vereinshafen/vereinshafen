<?php

namespace Vereinshafen\Core\SecondFactor;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Mail\InvalidMailAddressException;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Security\AccountProviders;
use Vereinshafen\Core\Security\MailRecipientInterface;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Settings\SecretBox;

/** Adding and removing second factors and recovery codes of an account, and who must have one (IAM-12, IAM-17 to IAM-19). */
#[Autoconfigure(public: true)]
final class SecondFactor
{
    public const string ADDED = 'core.second_factor_added';
    public const string REMOVED = 'core.second_factor_removed';
    public const string LABEL = 'Authenticator-App';

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretBox $secretBox,
        private readonly ClockInterface $clock,
        private readonly MailService $mail,
        private readonly SecurityKeys $securityKeys,
        private readonly AccountProviders $providers,
        private readonly Actor $actor,
    ) {
    }

    public function has(string $principal): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ?', [$principal]) > 0;
    }

    public function recoveryCodesLeft(string $principal): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__recovery_code WHERE principal = ? AND used_at IS NULL', [$principal]);
    }

    /** True when a role the principal holds, in any area, requires a second factor; never for the administrator. */
    public function requiredFor(PrincipalInterface $principal): bool
    {
        if ($principal->isAdministrator()) {
            return false;
        }

        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(g.id)')
            ->from(RoleGrant::class, 'g')
            ->join('g.role', 'r')
            ->where('g.principalKey = :key AND r.secondFactorRequired = true')
            ->setParameter('key', $principal->key())
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Stores the app when the code of the secret is right now; when the account has no factor yet
     * the recovery codes (as shown to the account) replace its codes. Mails the account.
     *
     * @param list<string> $recoveryCodes
     */
    public function addTotp(string $principal, string $secret, string $code, array $recoveryCodes): bool
    {
        $this->actor->requireOwn($principal);
        $now = $this->clock->now();
        $step = Totp::matchStep($secret, str_replace(' ', '', $code), $now->getTimestamp());
        if ($step === null) {
            return false;
        }
        $time = DateTimeImmutable::createFromInterface($now)->setTimezone(new DateTimeZone('UTC'));
        $this->connection->transactional(function () use ($principal, $secret, $step, $time, $recoveryCodes): void {
            if (!$this->has($principal)) {
                $this->storeCodes($principal, $recoveryCodes);
            }
            $this->connection->insert('core__second_factor', [
                'principal' => $principal,
                'kind' => 'totp',
                'label' => self::LABEL,
                'data' => json_encode(['secret' => $this->secretBox->seal($secret), 'step' => $step], JSON_THROW_ON_ERROR),
                'created_at' => $time,
                'last_used_at' => $time,
            ], ['created_at' => Types::DATETIME_IMMUTABLE, 'last_used_at' => Types::DATETIME_IMMUTABLE]);
        });
        $this->notify($principal, self::ADDED);

        return true;
    }

    /**
     * Removes the authenticator apps of the account and mails it; the recovery codes go with the last factor.
     *
     * @throws FactorRequiredException when no factor would be left and a role requires one
     */
    public function removeTotp(PrincipalInterface $principal): void
    {
        $this->actor->requireOwn($principal->key());
        $key = $principal->key();
        $others = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ? AND kind <> ?', [$key, 'totp']);
        if ($others === 0 && $this->requiredFor($principal)) {
            throw new FactorRequiredException();
        }
        $this->connection->executeStatement('DELETE FROM core__second_factor WHERE principal = ? AND kind = ?', [$key, 'totp']);
        if ($others === 0) {
            $this->connection->executeStatement('DELETE FROM core__recovery_code WHERE principal = ?', [$key]);
        }
        $this->notify($key, self::REMOVED);
    }

    public function hasTotp(string $principal): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ? AND kind = ?', [$principal, 'totp']) > 0;
    }

    /** @return list<array{id: int, label: string, createdAt: DateTimeImmutable, lastUsedAt: ?DateTimeImmutable}> oldest first */
    public function keys(string $principal): array
    {
        $keys = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, label, created_at, last_used_at FROM core__second_factor WHERE principal = ? AND kind = ? ORDER BY id', [$principal, SecurityKeys::KIND]) as $row) {
            $keys[] = [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'createdAt' => self::utc((string) $row['created_at']),
                'lastUsedAt' => $row['last_used_at'] === null ? null : self::utc((string) $row['last_used_at']),
            ];
        }

        return $keys;
    }

    /** Creation options for the principal (user name = its mail address, else its display name). */
    public function keyCreationOptions(PrincipalInterface $principal, string $challenge): string
    {
        return $this->securityKeys->creationOptions($principal->key(), $this->userName($principal), $principal->displayName(), $challenge);
    }

    /**
     * Stores the key under $label when the registration is right; with no factor yet it also stores
     * $recoveryCodes. Mails the account.
     *
     * @param list<string> $recoveryCodes
     *
     * @return bool false: refused, nothing stored
     */
    public function addKey(PrincipalInterface $principal, string $label, string $challenge, string $responseJson, array $recoveryCodes): bool
    {
        $this->actor->requireOwn($principal->key());
        $key = $principal->key();
        $record = $this->securityKeys->verifyRegistration($key, $this->userName($principal), $principal->displayName(), $challenge, $responseJson);
        if ($record === null) {
            return false;
        }
        $time = DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));
        $this->connection->transactional(function () use ($key, $label, $record, $time, $recoveryCodes): void {
            if (!$this->has($key)) {
                $this->storeCodes($key, $recoveryCodes);
            }
            $this->connection->insert('core__second_factor', [
                'principal' => $key,
                'kind' => SecurityKeys::KIND,
                'label' => $label,
                'data' => $record,
                'created_at' => $time,
                'last_used_at' => null,
            ], ['created_at' => Types::DATETIME_IMMUTABLE, 'last_used_at' => Types::DATETIME_IMMUTABLE]);
        });
        $this->notify($key, self::ADDED);

        return true;
    }

    /**
     * Removes one key of the principal (nothing for another's id) and mails the account; the recovery codes go with the last factor.
     *
     * @throws FactorRequiredException when it is the last factor and a role requires one
     */
    public function removeKey(PrincipalInterface $principal, int $id): void
    {
        $this->actor->requireOwn($principal->key());
        $key = $principal->key();
        $exists = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE id = ? AND principal = ? AND kind = ?', [$id, $key, SecurityKeys::KIND]);
        if ($exists === 0) {
            return;
        }
        $others = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ? AND id <> ?', [$key, $id]);
        if ($others === 0 && $this->requiredFor($principal)) {
            throw new FactorRequiredException();
        }
        $this->connection->executeStatement('DELETE FROM core__second_factor WHERE id = ? AND principal = ?', [$id, $key]);
        if ($others === 0) {
            $this->connection->executeStatement('DELETE FROM core__recovery_code WHERE principal = ?', [$key]);
        }
        $this->notify($key, self::REMOVED);
    }

    private function userName(PrincipalInterface $principal): string
    {
        $address = $principal instanceof MailRecipientInterface ? $principal->mailAddress() : null;

        return $address !== null && trim($address) !== '' ? $address : $principal->displayName();
    }

    private static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * Ten new recovery codes; the old ones, used or not, stop working.
     *
     * @return list<string> the codes as shown to the account
     */
    public function newRecoveryCodes(string $principal): array
    {
        $this->actor->requireOwn($principal);
        $codes = RecoveryCodes::generate();
        $this->connection->transactional(fn() => $this->storeCodes($principal, $codes));

        return $codes;
    }

    /** Removes every factor and recovery code of the account and mails it; the administrator's only when the system acts. */
    public function resetFor(string $principal): void
    {
        if ($principal === 'admin') {
            $this->actor->requireSystem();
        }
        $this->actor->require('core.second_factor.reset');
        $this->removeAll($principal);
        $this->notify($principal, self::REMOVED);
    }

    /** Removes every factor and recovery code of the account without a mail. */
    public function forget(string $principal): void
    {
        $this->actor->requireSystem();
        $this->removeAll($principal);
    }

    private function removeAll(string $principal): void
    {
        $this->connection->transactional(function () use ($principal): void {
            $this->connection->executeStatement('DELETE FROM core__second_factor WHERE principal = ?', [$principal]);
            $this->connection->executeStatement('DELETE FROM core__recovery_code WHERE principal = ?', [$principal]);
        });
    }

    /** @param list<string> $codes */
    private function storeCodes(string $principal, array $codes): void
    {
        $this->connection->executeStatement('DELETE FROM core__recovery_code WHERE principal = ?', [$principal]);
        foreach ($codes as $code) {
            $this->connection->insert('core__recovery_code', ['principal' => $principal, 'code_hash' => RecoveryCodes::hash($code), 'used_at' => null], ['used_at' => Types::DATETIME_IMMUTABLE]);
        }
    }

    private function notify(string $key, string $template): void
    {
        foreach ($this->providers->all() as $provider) {
            $principal = $provider->loadByKey($key);
            if ($principal === null) {
                continue;
            }
            $address = $principal instanceof MailRecipientInterface ? $principal->mailAddress() : null;
            if ($address === null || trim($address) === '') {
                return;
            }
            try {
                $this->mail->sendTemplate($template, new MailAddress($address), ['name' => $principal->displayName()]);
            } catch (InvalidMailAddressException) {
            }

            return;
        }
    }
}
