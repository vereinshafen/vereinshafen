<?php

namespace Vereinshafen\Login;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\AdministratorContact;
use Vereinshafen\Core\Security\NoAdministratorException;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\MembersModule;

/** Issues invitation and reset links and mails them; the plain token never leaves this class except inside the mail. */
final readonly class LoginLinks
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private Actor $actor,
        private LoginAccess $access,
        private RoleGranting $granting,
        private MemberDirectory $directory,
        private MailService $mail,
        private AdministratorContact $administrator,
        private RateLimiterFactoryInterface $loginResetLimiter,
        private RateLimiterFactoryInterface $loginResetClientLimiter,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(APP_URL)%')]
        private string $appUrl,
    ) {
    }

    /**
     * For an account holding members.read and at least one grantable role.
     *
     * @throws AccessDeniedException
     * @throws \Vereinshafen\Members\Member\MemberNotFoundException
     */
    public function invite(int $memberId): void
    {
        $actor = $this->actor->require(MembersModule::READ);
        if ($this->granting->grantable($actor) === []) {
            throw new AccessDeniedException('No role may be granted.');
        }
        $member = $this->directory->get($memberId);
        if (!$this->access->mayLogIn($member)) {
            throw new AccessDeniedException('The member may not log in.');
        }
        $name = trim($member->firstName . ' ' . $member->lastName);
        $this->mailLink('login.invitation', 'login_invitation', TokenPurpose::Invitation, $memberId, new MailAddress((string) $member->email, $name), $name);
    }

    /** The system only; answers nothing whether the address is known or not. */
    public function sendReset(string $address, string $client): void
    {
        $this->actor->requireSystem();
        if (!$this->loginResetClientLimiter->create($client)->consume()->isAccepted()) {
            return;
        }
        if ($this->isAdministrator($address)) {
            if ($this->loginResetLimiter->create('administrator')->consume()->isAccepted()) {
                $admin = $this->administrator->address();
                $this->mailLink('login.reset', 'login_reset', TokenPurpose::AdminReset, 1, $admin, $admin->name);
            }

            return;
        }
        $member = $this->directory->byEmail($address);
        if ($member === null || !$this->access->mayLogIn($member)) {
            return;
        }
        // Counted per account: other forms of the same address reach the same member.
        if (!$this->loginResetLimiter->create('member:' . $member->id)->consume()->isAccepted()) {
            return;
        }
        $name = trim($member->firstName . ' ' . $member->lastName);
        $this->mailLink('login.reset', 'login_reset', TokenPurpose::Reset, $member->id, new MailAddress((string) $member->email, $name), $name);
    }

    private function mailLink(string $template, string $route, TokenPurpose $purpose, int $memberId, MailAddress $to, string $name): void
    {
        $link = rtrim($this->appUrl, '/') . $this->urls->generate($route, ['token' => $this->issue($memberId, $purpose)]);
        $until = $this->clock->now()->modify($purpose->lifetime())->setTimezone(new DateTimeZone('Europe/Berlin'));
        $this->mail->sendTemplate($template, $to, [
            'name' => $name,
            'link' => $link,
            'valid_until' => $until->format('d.m.Y H:i'),
        ]);
    }

    /** Invalidates earlier unused tokens of the same purpose and member; returns the plain token. */
    private function issue(int $memberId, TokenPurpose $purpose): string
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));
        foreach ($this->entityManager->getRepository(Token::class)->findBy(['memberId' => $memberId, 'purpose' => $purpose->value, 'usedAt' => null]) as $earlier) {
            $earlier->markUsed($now);
        }
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->entityManager->persist(new Token($memberId, $purpose->value, hash('sha256', $plain), $now->modify($purpose->lifetime())));
        $this->entityManager->flush();

        return $plain;
    }

    /** True when the address is the administrator's (any case). */
    private function isAdministrator(string $address): bool
    {
        try {
            return mb_strtolower($this->administrator->address()->address) === mb_strtolower($address);
        } catch (NoAdministratorException) {
            return false;
        }
    }
}
