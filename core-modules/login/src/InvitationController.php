<?php

namespace Vereinshafen\Login;

use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\MembersModule;

/** Sends invitations and lets the invited member set a password. */
final class InvitationController extends AbstractController
{
    public function __construct(
        private readonly LoginTokens $tokens,
        private readonly LoginAccess $access,
        private readonly RoleGranting $granting,
        private readonly MemberDirectory $directory,
        private readonly MailService $mail,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $appUrl,
    ) {
    }

    #[IsGranted(MembersModule::READ)]
    #[Route('/members/{id}/invitation', name: 'login_invite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function invite(int $id, Request $request): RedirectResponse
    {
        $actor = $this->getUser();
        if (!$actor instanceof PrincipalInterface
            || !$this->isCsrfTokenValid(InvitationAction::csrfId($id), (string) $request->request->get('_token'))
            || $this->granting->grantable($actor) === []) {
            throw new AccessDeniedHttpException('Not allowed.');
        }
        $member = $this->directory->get($id);
        if (!$this->access->mayLogIn($member)) {
            throw new AccessDeniedHttpException('The member may not log in.');
        }
        $token = $this->tokens->issue($id, TokenPurpose::Invitation);
        $link = rtrim($this->appUrl, '/') . $this->urls->generate('login_invitation', ['token' => $token]);
        $until = $this->clock->now()->modify(TokenPurpose::Invitation->lifetime())->setTimezone(new DateTimeZone('Europe/Berlin'));
        $name = trim($member->firstName . ' ' . $member->lastName);
        $this->mail->sendTemplate('login.invitation', new MailAddress((string) $member->email, $name), [
            'name' => $name,
            'link' => $link,
            'valid_until' => $until->format('d.m.Y H:i'),
        ]);
        $this->addFlash('success', $this->translator->trans('invitation.sent', [], 'login'));

        return $this->redirectToRoute('members_show', ['id' => $id], 303);
    }

    #[Route('/invitation/{token}', name: 'login_invitation', requirements: ['token' => '[A-Za-z0-9_\-]+'], methods: ['GET', 'POST'], options: ['public' => true])]
    public function accept(string $token, Request $request): Response
    {
        if ($this->tokens->memberOf($token, TokenPurpose::Invitation) === null) {
            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }
        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{password: string} $data */
            $data = $form->getData();
            if ($this->scope->run(fn() => $this->tokens->redeem($token, TokenPurpose::Invitation, $data['password']))) {
                $this->addFlash('success', $this->translator->trans('invitation.done', [], 'login'));

                return $this->redirectToRoute('core_login', [], 303);
            }

            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }

        return $this->render('@Login/invitation/set.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
