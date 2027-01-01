<?php

namespace Vereinshafen\User\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Settings\ClubName;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Form\SetupType;
use Vereinshafen\User\Repository\UserRepository;

final class SetupController extends AbstractController
{
    #[Route('/setup', name: 'setup')]
    #[IsGranted('PUBLIC_ACCESS')]
    public function __invoke(
        Request $request,
        UserRepository $users,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager,
        ClubName $clubName,
        Security $security
    ): Response {
        if ($users->count([]) > 0) {
            return $this->redirectToRoute('login');
        }

        $form = $this->createForm(SetupType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $user = new User($data['email'], true);
            $user->setPassword($hasher->hashPassword($user, $data['password']));
            $entityManager->persist($user);
            $entityManager->flush();
            $clubName->set($data['club_name']);

            return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('dashboard');
        }

        if ($form->isSubmitted()) {
            $this->addFlash('danger', 'user.setup.refused');
        }

        return $this->render('user/setup.html.twig', ['form' => $form]);
    }
}
