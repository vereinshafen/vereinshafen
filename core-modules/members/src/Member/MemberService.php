<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Members\SelfService\EmailChange;

/** Creates, changes and deletes members; the author of a change is who acts (nobody acting is refused). */
#[Autoconfigure(public: true)]
final class MemberService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MailService $mails,
        private readonly MemberRepository $members,
        #[Autowire(service: 'members.member_writer')]
        private readonly MemberWriter $writer,
        private readonly Actor $actor,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
    ) {
    }

    /** @param array<int, string|bool|DateTimeImmutable|null> $custom by field id; a field not named keeps its value */
    public function create(MemberInput $input, array $custom = []): Member
    {
        return $this->writer->create($input, $custom, $this->author());
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     *
     * @return list<string> the changed field identifiers, empty when nothing differed
     */
    public function update(Member $member, MemberInput $input, array $custom = []): array
    {
        return $this->writer->update($member, $input, $custom, $this->author());
    }

    public function delete(Member $member): void
    {
        $id = (int) $member->getId();
        $email = $member->getEmail();
        $this->entityManager->wrapInTransaction(function () use ($member, $email, $id): void {
            $this->entityManager->remove($member);
            $this->entityManager->flush();
            foreach ([MemberChange::class, EmailChange::class] as $class) {
                $this->entityManager->createQuery('DELETE FROM ' . $class . ' e WHERE e.memberId = :id')->setParameter('id', $id)->execute();
            }
            if ($email !== null && trim($email) !== '') {
                $this->mails->forgetAddress($email, $this->members->namesWithAddress($email));
            }
        });
        $this->scope->run(fn() => $this->dispatcher->dispatch(new MemberDeleted($id)));
    }

    private function author(): string
    {
        return ($this->actor->principal() ?? throw new AccessDeniedException('Nobody acts.'))->key();
    }
}
