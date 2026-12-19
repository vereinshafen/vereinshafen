<?php

namespace Vereinshafen\Core\Security;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class PasswordController extends AbstractController
{
    #[Route('/system/password', name: 'core_password', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function change(Request $request, AdminPassword $passwords, Security $security, TranslatorInterface $translator): Response
    {
        $admin = $this->getUser();
        \assert($admin instanceof Admin);

        $form = $this->createForm(ChangePasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{new_password: string} $data */
            $data = $form->getData();
            $passwords->change($admin, $data['new_password']);
            // The new hash ends every other session; this one logs in again.
            $security->login($admin, 'form_login', 'main');
            $this->addFlash('success', $translator->trans('password.done', [], 'core'));

            return $this->redirectToRoute('core_dashboard', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/password.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
