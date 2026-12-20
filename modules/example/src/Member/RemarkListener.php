<?php

namespace Vereinshafen\Example\Member;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Example\Remark;
use Vereinshafen\Members\Member\MemberDeleted;
use Vereinshafen\Members\Member\MemberSaved;

final readonly class RemarkListener
{
    public function __construct(private EntityManagerInterface $entities, private RemarkCarrier $carrier)
    {
    }

    #[AsEventListener]
    public function saved(MemberSaved $event): void
    {
        $text = $this->carrier->take($event->id);
        if ($text === null) {
            return;
        }
        $remark = $this->entities->find(Remark::class, $event->id);
        if ($text === '') {
            if ($remark !== null) {
                $this->entities->remove($remark);
            }
        } elseif ($remark === null) {
            $this->entities->persist(new Remark($event->id, $text));
        } else {
            $remark->setText($text);
        }
        $this->entities->flush();
    }

    #[AsEventListener]
    public function deleted(MemberDeleted $event): void
    {
        $this->entities->createQuery('DELETE ' . Remark::class . ' r WHERE r.memberId = :id')->setParameter('id', $event->id)->execute();
    }
}
