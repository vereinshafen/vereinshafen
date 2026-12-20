<?php

namespace Vereinshafen\Members\Rank;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;

#[Autoconfigure(public: true)]
final class RankService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RankRepository $ranks,
    ) {
    }

    /** @throws InvalidNameException */
    public function create(string $name, FeeKind $feeKind, FeeInterval $feeInterval, int $feeCents): Rank
    {
        $rank = new Rank($this->validName($name), $feeKind, $feeInterval, $feeCents);
        $this->entityManager->persist($rank);
        $this->entityManager->flush();

        return $rank;
    }

    /** @throws InvalidNameException */
    public function update(Rank $rank, string $name, FeeKind $feeKind, FeeInterval $feeInterval, int $feeCents): void
    {
        $rank->update($this->validName($name, $rank), $feeKind, $feeInterval, $feeCents);
        $this->entityManager->flush();
    }

    /** @throws InUseException */
    public function delete(Rank $rank): void
    {
        $members = $this->ranks->memberCount($rank);
        if ($members > 0) {
            throw new InUseException($members);
        }
        $this->entityManager->remove($rank);
        $this->entityManager->flush();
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
