<?php

namespace Vereinshafen\Members\Rank;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

#[Autoconfigure(public: true)]
final class RankService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RankRepository $ranks,
        private readonly Actor $actor,
        private readonly InputRules $rules,
    ) {
    }

    /** @return array{fee: list<Constraint>} the rules of the fee in cents; RankType takes them */
    public static function constraints(): array
    {
        return ['fee' => [new NotBlank(), new PositiveOrZero()]];
    }

    /** @throws InvalidNameException|InputRefusedException */
    public function create(string $name, FeeKind $feeKind, FeeInterval $feeInterval, int $feeCents): Rank
    {
        $this->actor->require(MembersModule::WRITE);
        $name = $this->validName($name);
        $this->checkFee($feeCents);
        $rank = new Rank($name, $feeKind, $feeInterval, $feeCents);
        $this->entityManager->persist($rank);
        $this->entityManager->flush();

        return $rank;
    }

    /** @throws InvalidNameException|InputRefusedException */
    public function update(Rank $rank, string $name, FeeKind $feeKind, FeeInterval $feeInterval, int $feeCents): void
    {
        $this->actor->require(MembersModule::WRITE);
        $name = $this->validName($name, $rank);
        $this->checkFee($feeCents);
        $rank->update($name, $feeKind, $feeInterval, $feeCents);
        $this->entityManager->flush();
    }

    /** @throws InUseException */
    public function delete(Rank $rank): void
    {
        $this->actor->require(MembersModule::WRITE);
        $members = $this->ranks->memberCount($rank);
        if ($members > 0) {
            throw new InUseException($members);
        }
        $this->entityManager->remove($rank);
        $this->entityManager->flush();
    }

    private function checkFee(int $feeCents): void
    {
        $this->rules->check(['fee' => [$feeCents, self::constraints()['fee']]]);
    }

    private function validName(string $name, ?Rank $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->ranks->nameTaken($name, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
