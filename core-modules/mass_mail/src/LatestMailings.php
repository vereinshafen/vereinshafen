<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/** The newest mass mails for the dashboard. */
#[Autoconfigure(public: true)]
final class LatestMailings
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return list<LatestMailing> without drafts, newest date first (finished, while sending created), ties by the higher id */
    public function latest(int $limit): array
    {
        /** @var list<Mailing> $mailings */
        $mailings = $this->entityManager->createQueryBuilder()
            ->select('m', 'COALESCE(m.finishedAt, m.createdAt) AS HIDDEN shown')
            ->from(Mailing::class, 'm')
            ->where('m.state != :draft')
            ->setParameter('draft', MailingState::Draft)
            ->orderBy('shown', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
        if ($mailings === []) {
            return [];
        }

        /** @var list<array{mailing: numeric-string|int, recipients: numeric-string|int, failed: numeric-string|int|null, unclear: numeric-string|int|null}> $counts */
        $counts = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(r.mailing) AS mailing', 'COUNT(r.id) AS recipients', 'SUM(CASE WHEN r.state = :failed THEN 1 ELSE 0 END) AS failed', 'SUM(CASE WHEN r.state = :unclear THEN 1 ELSE 0 END) AS unclear')
            ->from(Recipient::class, 'r')
            ->where('r.mailing IN (:mailings)')
            ->andWhere('r.state != :noAddress')
            ->setParameter('mailings', $mailings)
            ->setParameter('failed', RecipientState::Failed)
            ->setParameter('unclear', RecipientState::Unclear)
            ->setParameter('noAddress', RecipientState::NoAddress)
            ->groupBy('r.mailing')
            ->getQuery()
            ->getArrayResult();
        $byMailing = [];
        foreach ($counts as $count) {
            $byMailing[(int) $count['mailing']] = $count;
        }

        $latest = [];
        foreach ($mailings as $mailing) {
            $id = (int) $mailing->getId();
            $count = $byMailing[$id] ?? null;
            $latest[] = new LatestMailing(
                $id,
                $mailing->getSubject(),
                $mailing->getState(),
                $mailing->getFinishedAt() ?? $mailing->getCreatedAt(),
                (int) ($count['recipients'] ?? 0),
                (int) ($count['failed'] ?? 0),
                (int) ($count['unclear'] ?? 0),
            );
        }

        return $latest;
    }
}
