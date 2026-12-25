<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\ChangePasswordType;

/** A member changes the own password; the current session stays, others end with the old hash. */
final class PasswordController extends AbstractController
{
    #[Route('/password', name: 'login_password', methods: ['GET', 'POST'], options: ['login_only' => true])]
    public function change(
        Request $request,
        MemberPasswords $passwords,
        MemberAccountProvider $accounts,
        Security $security,
        TranslatorInterface $translator,
    ): Response {
        $member = $this->getUser();
        if (!$member instanceof MemberPrincipal) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(ChangePasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{new_password: string} $data */
            $data = $form->getData();
            $passwords->set($member->memberId(), $data['new_password']);
            $changed = $accounts->loadByKey($member->key());
            if ($changed !== null) {
                $security->login($changed, 'form_login', 'main');
            }
            $this->addFlash('success', $translator->trans('password.done', [], 'core'));

            return $this->redirectToRoute('core_dashboard', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/password.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
