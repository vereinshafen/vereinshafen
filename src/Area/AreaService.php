<?php

namespace Vereinshafen\Core\Area;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InvalidNameException;

final class AreaService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AreaRepository $areas,
        private readonly ClockInterface $clock,
        private readonly Actor $actor,
    ) {
    }

    /** @throws InvalidNameException */
    public function create(string $name): Area
    {
        $this->actor->require('core.roles.manage');
        $area = new Area($this->validName($name));
        $this->entityManager->persist($area);
        $this->entityManager->flush();

        return $area;
    }

    /** @throws InvalidNameException */
    public function rename(Area $area, string $name): void
    {
        $this->actor->require('core.roles.manage');
        $area->rename($this->validName($name, $area));
        $this->entityManager->flush();
    }

    public function archive(Area $area): void
    {
        $this->actor->require('core.roles.manage');
        if ($area->isArchived()) {
            return;
        }
        $area->archiveAt(DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->entityManager->flush();
    }

    public function restore(Area $area): void
    {
        $this->actor->require('core.roles.manage');
        $area->archiveAt(null);
        $this->entityManager->flush();
    }

    private function validName(string $name, ?Area $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->areas->nameTaken($name, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
