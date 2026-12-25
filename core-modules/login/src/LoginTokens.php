<?php

namespace Vereinshafen\Login;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Security\AdminPassword;

/** Invitation and reset tokens: random, stored as a hash, used once. */
final readonly class LoginTokens
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private MemberPasswords $passwords,
        private AdminPassword $adminPassword,
        private Actor $actor,
    ) {
    }

    /** The system only. Ends every open token of the member, whatever its purpose. */
    public function endAllOf(int $memberId): void
    {
        $this->actor->requireSystem();
        $now = $this->now();
        foreach ($this->entityManager->getRepository(Token::class)->findBy(['memberId' => $memberId, 'usedAt' => null]) as $open) {
            $open->markUsed($now);
        }
        $this->entityManager->flush();
    }

    /** The member of a valid, unused, unexpired token; null otherwise. */
    public function memberOf(string $token, TokenPurpose $purpose): ?int
    {
        return $this->find($token, $purpose)?->getMemberId();
    }

    /** The system only. Sets the password and marks the token used; false when the token is no longer valid. */
    public function redeem(string $token, TokenPurpose $purpose, string $plainPassword): bool
    {
        $this->actor->requireSystem();
        $found = $this->find($token, $purpose);
        if ($found === null) {
            return false;
        }
        if ($purpose === TokenPurpose::AdminReset) {
            $this->adminPassword->reset($plainPassword);
        } else {
            $this->passwords->set($found->getMemberId(), $plainPassword);
        }
        // Only a password that was taken uses the link up.
        $found->markUsed($this->now());
        $this->entityManager->flush();

        return true;
    }

    private function find(string $token, TokenPurpose $purpose): ?Token
    {
        $found = $this->entityManager->getRepository(Token::class)->findOneBy(['tokenHash' => self::hash($token), 'purpose' => $purpose->value]);
        if ($found === null || $found->getUsedAt() !== null || $found->getExpiresAt() <= $this->now()) {
            return null;
        }

        return $found;
    }

    private function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
