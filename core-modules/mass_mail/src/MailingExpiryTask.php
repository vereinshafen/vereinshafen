<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Core\Background\ScheduledTaskInterface;

/** Once a day: deletes done and stopped mailings whose end is older than the period. */
final readonly class MailingExpiryTask implements ScheduledTaskInterface
{
    public function __construct(
        private MailingSettings $settings,
        private MailingService $mailings,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function key(): string
    {
        return 'mass_mail.expire';
    }

    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return $lastRun === null || $lastRun->modify('+1 day') <= $now;
    }

    public function run(): void
    {
        $days = $this->settings->keepDays();
        if ($days === null) {
            return;
        }
        $limit = new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC'));
        /** @var list<array{id: int}> $rows */
        $rows = $this->entityManager->createQuery('SELECT m.id FROM ' . Mailing::class . ' m WHERE m.state IN (:ended) AND m.finishedAt < :limit')
            ->setParameter('ended', [MailingState::Done, MailingState::Stopped])
            ->setParameter('limit', $limit, Types::DATETIME_IMMUTABLE)
            ->getArrayResult();
        foreach ($rows as $row) {
            $this->mailings->delete((int) $row['id']);
        }
    }
}
