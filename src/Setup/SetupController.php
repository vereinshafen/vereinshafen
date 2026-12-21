<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\AdminRepository;

final class SetupController extends AbstractController
{
    #[Route('/setup', name: 'core_setup', methods: ['GET', 'POST'], options: ['public' => true])]
    public function setup(Request $request, AdminRepository $admins, AdminSetup $setup, TranslatorInterface $translator, RestoreFolder $restore): Response
    {
        if ($admins->exists()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(SetupType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{club_name: string, username: string, email: string, password: string} $data */
            $data = $form->getData();
            $restore->abandon();
            $setup->run($data['club_name'], $data['username'], $data['email'], $data['password']);
            $this->addFlash('success', $translator->trans('setup.done', [], 'core'));

            return $this->redirectToRoute('core_login', [], Response::HTTP_SEE_OTHER);
        }

        $limit = UploadedFile::getMaxFilesize();

        return $this->render('setup/setup.html.twig', ['form' => $form, 'archives' => $restore->archives(), 'upload_limit' => $limit, 'upload_size' => rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',')], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
