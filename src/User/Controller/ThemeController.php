<?php

namespace Vereinshafen\User\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\User\Entity\User;

final class ThemeController extends AbstractController
{
    #[Route('/theme/{theme}', name: 'theme', requirements: ['theme' => 'light|dark|device'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function theme(string $theme, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        $user = $this->getUser();
        assert($user instanceof User);

        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'user.form_refused');
        } else {
            $user->setTheme($theme === 'device' ? null : $theme);
            $entityManager->flush();
        }

        $referer = $request->headers->get('Referer', '');
        if (str_starts_with($referer, $request->getSchemeAndHttpHost() . '/')) {
            return new RedirectResponse($referer);
        }

        return $this->redirectToRoute('dashboard');
    }
}
