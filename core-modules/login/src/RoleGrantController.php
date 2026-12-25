<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Role\RoleGrantRefusedException;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Members\Member\MemberDirectory;

/** Grants and revokes roles from the card "Rollen" of the member's page. */
final class RoleGrantController extends AbstractController
{
    public function __construct(
        private readonly RoleGranting $granting,
        private readonly MemberDirectory $directory,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/members/{id}/grants', name: 'login_grant', requirements: ['id' => '\d+'], methods: ['POST'], options: ['login_only' => true])]
    public function grant(int $id, Request $request): RedirectResponse
    {
        $actor = $this->check($id, $request);
        $role = $request->request->getInt('role');
        $area = $request->request->get('area');
        try {
            $this->granting->grant($actor, 'member:' . $id, $role, is_numeric($area) ? (int) $area : null);
        } catch (RoleGrantRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->getMessage(), [], 'core'));
        }

        return $this->redirectToRoute('members_show', ['id' => $id], 303);
    }

    #[Route('/members/{id}/grants/{grant}/revoke', name: 'login_revoke', requirements: ['id' => '\d+', 'grant' => '\d+'], methods: ['POST'], options: ['login_only' => true])]
    public function revoke(int $id, int $grant, Request $request): RedirectResponse
    {
        $actor = $this->check($id, $request);
        if ($this->entityManager->find(RoleGrant::class, $grant)?->getPrincipalKey() !== 'member:' . $id) {
            throw new NotFoundHttpException();
        }
        try {
            $this->granting->revoke($actor, $grant);
        } catch (RoleGrantRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->getMessage(), [], 'core'));
        }

        return $this->redirectToRoute('members_show', ['id' => $id], 303);
    }

    private function check(int $id, Request $request): PrincipalInterface
    {
        $actor = $this->getUser();
        if (!$actor instanceof PrincipalInterface || !$this->isCsrfTokenValid('login-grants-' . $id, (string) $request->request->get('_token'))) {
            throw new AccessDeniedHttpException('Not allowed.');
        }
        $this->directory->get($id);

        return $actor;
    }
}
