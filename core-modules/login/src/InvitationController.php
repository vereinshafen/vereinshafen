<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Members\MembersModule;

/** Sends invitations and lets the invited member set a password. */
final class InvitationController extends AbstractController
{
    public function __construct(
        private readonly LoginTokens $tokens,
        private readonly LoginLinks $links,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
    ) {
    }

    #[IsGranted(MembersModule::READ)]
    #[Route('/members/{id}/invitation', name: 'login_invite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function invite(int $id, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(InvitationAction::csrfId($id), (string) $request->request->get('_token'))) {
            throw new AccessDeniedHttpException('Not allowed.');
        }
        try {
            $this->links->invite($id);
        } catch (AccessDeniedException $denied) {
            throw new AccessDeniedHttpException($denied->getMessage(), $denied);
        }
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
