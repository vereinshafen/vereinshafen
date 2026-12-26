<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Setup\SetupCompleted;

/** Leaves the bank account "Bankkonto" in the first area after the setup. */
final readonly class SetupAccountListener
{
    public function __construct(
        private AccountService $accounts,
        private AccountRepository $repository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    #[AsEventListener]
    public function setupCompleted(SetupCompleted $event): void
    {
        if ($this->repository->findAll() !== []) {
            return;
        }
        $area = $this->entityManager->find(Area::class, $event->areaId);
        if ($area === null) {
            return;
        }
        $opening = new DateTimeImmutable($this->clock->now()->format('Y') . '-01-01');
        $this->accounts->create('Bankkonto', AccountKinds::BANK, $area, 0, $opening);
    }
}
