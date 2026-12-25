<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\SecondFactor\SecondFactor;
use Vereinshafen\Members\Member\MemberDirectory;

/** The POST behind the reset button on the member's page (IAM-19). */
final class SecondFactorResetController extends AbstractController
{
    public function __construct(
        private readonly SecondFactor $secondFactor,
        private readonly MemberDirectory $directory,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/members/{id}/second-factor/reset', name: 'login_second_factor_reset', requirements: ['id' => '\d+'], methods: ['POST'], options: ['login_only' => true])]
    public function reset(int $id, Request $request): RedirectResponse
    {
        if (!$this->isGranted(CoreRights::SECOND_FACTOR_RESET)
            || !$this->isCsrfTokenValid(SecondFactorReset::csrfId($id), (string) $request->request->get('_token'))) {
            throw new AccessDeniedHttpException('Not allowed.');
        }
        $this->directory->get($id);
        $this->secondFactor->resetFor('member:' . $id);
        $this->addFlash('success', $this->translator->trans('second_factor_reset.done', [], 'login'));

        return $this->redirectToRoute('members_show', ['id' => $id], 303);
    }
}
