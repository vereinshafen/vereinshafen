<?php

namespace Vereinshafen\Example\Member;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Vereinshafen\Example\Remark;
use Vereinshafen\Members\Member\Member;

/** Deletes what is left of members deleted while this module was off; running twice does no harm. */
#[AsMessageHandler]
final readonly class RemoveOldRemarksHandler
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    public function __invoke(RemoveOldRemarks $message): void
    {
        $this->entities->createQuery(sprintf('DELETE %s r WHERE NOT EXISTS (SELECT m.id FROM %s m WHERE m.id = r.memberId)', Remark::class, Member::class))->execute();
    }
}
