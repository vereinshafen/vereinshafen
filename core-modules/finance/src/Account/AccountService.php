<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Finance\Booking\Booking;

#[Autoconfigure(public: true)]
final class AccountService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AccountRepository $accounts,
    ) {
    }

    /** @throws InvalidNameException */
    public function create(string $name, AccountKind $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate, ?string $identifier = null): Account
    {
        $account = new Account($this->validName($name), $kind, $area, $openingBalanceCents, $openingDate, self::normalise($identifier));
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return $account;
    }

    /**
     * @throws InvalidNameException
     * @throws OpeningDateException when a booking is older than $openingDate
     */
    public function update(Account $account, string $name, AccountKind $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate, ?string $identifier = null): void
    {
        $name = $this->validName($name, $account);
        $earliest = $this->entityManager->createQueryBuilder()
            ->select('COUNT(b.id)')
            ->from(Booking::class, 'b')
            ->where('b.account = :account AND b.bookedOn < :date')
            ->setParameter('account', $account)
            ->setParameter('date', $openingDate, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
        if ((int) $earliest > 0) {
            throw new OpeningDateException('A booking is older than the opening date.');
        }
        $account->update($name, $kind, $area, $openingBalanceCents, $openingDate);
        $account->setIdentifier(self::normalise($identifier));
        $this->entityManager->flush();
    }

    /** An IBAN without spaces in upper case, an e-mail address in lower case; null when blank. */
    public static function normalise(?string $identifier): ?string
    {
        $identifier = trim((string) $identifier);
        if ($identifier === '') {
            return null;
        }
        if (str_contains($identifier, '@')) {
            return mb_strtolower($identifier);
        }

        return strtoupper((string) preg_replace('/\s+/', '', $identifier));
    }

    private function validName(string $name, ?Account $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->accounts->nameTaken($name, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
