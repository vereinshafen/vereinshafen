<?php

namespace Vereinshafen\Setup\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Rights;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Setup\Form\SetupType;
use Vereinshafen\User\Entity\User;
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
        Settings $settings,
        Security $security,
        Rights $rights,
        TranslatorInterface $translator
    ): Response {
        if ($users->count([]) > 0) {
            return $this->redirectToRoute('login');
        }

        $form = $this->createForm(SetupType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $user = new User($data['email'], true);
            $user->setPassword($hasher->hashPassword($user, $data['password']));
            $board = new Role($translator->trans('setup.board_role'));
            $board->setRights($rights->names());
            $entityManager->persist($user);
            $entityManager->persist($board);
            $entityManager->persist(new Area($translator->trans('setup.club_area')));
            $entityManager->flush();
            $settings->set('app.club_name', $data['club_name']);

            return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('dashboard');
        }

        return $this->render('setup/index.html.twig', ['form' => $form]);
    }
}
