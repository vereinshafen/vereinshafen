<?php

namespace Vereinshafen\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Mail\Model\MailResult;
use Vereinshafen\User\Entity\User;

/**
 * Makes the link of the invitation and of the forgotten password and sends its mail.
 */
final class PasswordMailer
{
    public const int INVITATION_LIFETIME = 7 * 24 * 3600;
    public const int FORGOTTEN_LIFETIME = 3600;

    public function __construct(
        #[Autowire(service: 'app.password_link_handler')]
        private readonly LoginLinkHandlerInterface $handler,
        private readonly Mailer $mailer,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl
    ) {
    }

    public function sendInvitation(User $user): MailResult
    {
        return $this->send(
            $user,
            'user.invitation.subject',
            'user/mail/invitation.txt.twig',
            self::INVITATION_LIFETIME
        );
    }

    public function sendForgotten(User $user): MailResult
    {
        return $this->send(
            $user,
            'user.password.forgotten_subject',
            'user/mail/forgotten_password.txt.twig',
            self::FORGOTTEN_LIFETIME
        );
    }

    private function send(User $user, string $subject, string $template, int $lifetime): MailResult
    {
        // The request only carries APP_URL, so the link never starts with the address of the current request.
        $link = $this->handler->createLoginLink($user, Request::create($this->appUrl), $lifetime)->getUrl();

        return $this->mailer->send(
            $user->getEmail(),
            $this->translator->trans($subject),
            $this->twig->render($template, ['link' => $link])
        );
    }
}
