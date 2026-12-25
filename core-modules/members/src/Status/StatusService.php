<?php

namespace Vereinshafen\Members\Status;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

#[Autoconfigure(public: true)]
final class StatusService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StatusRepository $statuses,
        private readonly Actor $actor,
    ) {
    }

    /** @throws InvalidNameException */
    public function create(string $name, int $position): Status
    {
        $this->actor->require(MembersModule::WRITE);
        $status = new Status($this->validName($name), $position);
        $this->entityManager->persist($status);
        $this->entityManager->flush();

        return $status;
    }

    /** @throws InvalidNameException */
    public function update(Status $status, string $name, int $position): void
    {
        $this->actor->require(MembersModule::WRITE);
        $status->update($this->validName($name, $status), $position);
        $this->entityManager->flush();
    }

    /** @throws InUseException */
    public function delete(Status $status): void
    {
        $this->actor->require(MembersModule::WRITE);
        $members = $this->statuses->memberCount($status);
        if ($members > 0) {
            throw new InUseException($members);
        }
        $this->entityManager->remove($status);
        $this->entityManager->flush();
    }

    private function validName(string $name, ?Status $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->statuses->nameTaken($name, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
