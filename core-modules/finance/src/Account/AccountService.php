<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Core\Validation\RefusedMessage;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\FinanceModule;

#[Autoconfigure(public: true)]
final class AccountService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AccountRepository $accounts,
        private readonly Actor $actor,
        private readonly InputRules $rules,
        private readonly AccountKinds $kinds,
    ) {
    }

    /** @return array<string, list<Constraint>> the rules of the identifier; AccountType takes them */
    public static function constraints(): array
    {
        return ['identifier' => [new Length(max: 100)]];
    }

    /** @throws InvalidNameException|InputRefusedException */
    public function create(string $name, string $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate, ?string $identifier = null): Account
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $name = $this->validName($name);
        $this->checkInput($kind, $identifier, $area, null);
        $account = new Account($name, $kind, $area, $openingBalanceCents, $openingDate, self::normalise($identifier));
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return $account;
    }

    /**
     * @throws InvalidNameException|InputRefusedException
     * @throws OpeningDateException                       when a booking is older than $openingDate
     */
    public function update(Account $account, string $name, string $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate, ?string $identifier = null): void
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $name = $this->validName($name, $account);
        $this->checkInput($kind, $identifier, $area, $account);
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

    private function checkInput(string $kind, ?string $identifier, Area $area, ?Account $account): void
    {
        $refused = [];
        try {
            $this->rules->check(['identifier' => [$identifier, self::constraints()['identifier']]]);
        } catch (InputRefusedException $e) {
            $refused = $e->fields;
        }
        $running = $this->kinds->find($kind);
        if ($running === null) {
            if ($account?->getKind() !== $kind) {
                $refused['kind'] = [new RefusedMessage('The selected choice is invalid.')];
            }
        } elseif (!isset($refused['identifier']) && ($normalised = self::normalise($identifier)) !== null && ($reason = $running->checkIdentifier($normalised)) !== null) {
            $refused['identifier'] = [new RefusedMessage($reason, [], $running->translationDomain())];
        }
        if ($area->isArchived() && $account?->getArea()->getId() !== $area->getId()) {
            $refused['area'] = [new RefusedMessage('The selected choice is invalid.')];
        }
        if ($refused !== []) {
            throw new InputRefusedException($refused);
        }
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
