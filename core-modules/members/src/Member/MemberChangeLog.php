<?php

namespace Vereinshafen\Members\Member;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\PrincipalNames;

/** The rows of the card "Änderungen", newest first. */
final readonly class MemberChangeLog
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PrincipalNames $names,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return list<MemberChangeRow> */
    public function rows(int $memberId): array
    {
        /** @var list<MemberChange> $entries */
        $entries = $this->entityManager->createQuery('SELECT c FROM ' . MemberChange::class . ' c WHERE c.memberId = :id ORDER BY c.at DESC, c.id DESC')
            ->setParameter('id', $memberId)
            ->getResult();

        return array_map(fn(MemberChange $entry): MemberChangeRow => new MemberChangeRow(
            $entry->getAt(),
            $this->names->of($entry->getPrincipalKey()),
            $this->labels($entry->getFields()),
        ), $entries);
    }

    /**
     * German labels of field identifiers, in the given order.
     *
     * @param list<string> $fields
     *
     * @return list<string>
     */
    public function labels(array $fields): array
    {
        return array_map(
            fn(string $field): string => str_starts_with($field, 'custom:')
                ? substr($field, 7)
                : $this->translator->trans('member.change.field.' . $field, [], 'members'),
            $fields
        );
    }
}
