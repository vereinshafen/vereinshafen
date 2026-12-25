<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Security\AdminRepository;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

final class SetupController extends AbstractController
{
    private const string SESSION_KEY = 'core.setup.first_page';

    public function __construct(
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
        private readonly InputRules $rules,
    ) {
    }

    #[Route('/setup', name: 'core_setup', methods: ['GET', 'POST'], options: ['public' => true])]
    public function setup(Request $request, AdminRepository $admins, AdminSetup $setup, TranslatorInterface $translator, RestoreFolder $restore): Response
    {
        if ($admins->exists()) {
            throw $this->createNotFoundException();
        }

        $session = $request->getSession();
        /** @var array{club_name: string, email: string, password_hash: string}|null $first */
        $first = $session->get(self::SESSION_KEY);
        $pageOne = $request->query->get('page') === '1';

        if ($request->isMethod('POST') && $request->request->has('first_member')) {
            if ($first === null) {
                $this->addFlash('warning', $translator->trans('setup.session_lost', [], 'core'));

                return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
            }

            return $this->secondPage($request, $first, $setup, $translator, $restore);
        }

        if ($first !== null && !$pageOne && !$request->isMethod('POST')) {
            return $this->render('setup/first_member.html.twig', ['form' => $this->createForm(FirstMemberType::class, null, ['admin_email' => $first['email']])]);
        }

        $form = $this->createForm(SetupType::class, $pageOne && $first !== null ? ['club_name' => $first['club_name'], 'email' => $first['email']] : null);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{club_name: string, email: string, password: string} $data */
            $data = $form->getData();
            $session->set(self::SESSION_KEY, ['club_name' => $data['club_name'], 'email' => $data['email'], 'password_hash' => $setup->hashAdminPassword($data['password'])]);

            return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
        }

        $limit = UploadedFile::getMaxFilesize();

        return $this->render('setup/setup.html.twig', ['form' => $form, 'archives' => $restore->archives(), 'upload_limit' => $limit, 'upload_size' => rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',')], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** @param array{club_name: string, email: string, password_hash: string} $first */
    private function secondPage(Request $request, array $first, AdminSetup $setup, TranslatorInterface $translator, RestoreFolder $restore): Response
    {
        $form = $this->createForm(FirstMemberType::class, null, ['admin_email' => $first['email']]);
        $form->handleRequest($request);
        $member = null;
        $skipButton = $form->get('skip');
        $skip = $form->isSubmitted() && $skipButton instanceof SubmitButton && $skipButton->isClicked();
        if ($skip && $form->getErrors()->count() > 0) {
            // The form's own errors (the CSRF token): skipping is refused like any other send.
            return $this->render('setup/first_member.html.twig', ['form' => $form], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
        }
        if (!$skip) {
            if (!$form->isSubmitted() || !$form->isValid()) {
                return $this->render('setup/first_member.html.twig', ['form' => $form], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
            }
            /** @var array{first_name: string, last_name: string, email: string, password: string} $data */
            $data = $form->getData();
            $member = new FirstMember($data['first_name'], $data['last_name'], trim($data['email']), $setup->hashMemberPassword($data['password']));
        }

        $restore->abandon();
        // The listeners of SetupCompleted run inside it as the system.
        try {
            $this->scope->run(static fn() => $setup->run($first['club_name'], $first['email'], $first['password_hash'], $member));
        } catch (InputRefusedException $refusal) {
            $this->rules->onto($form, $refusal);

            return $this->render('setup/first_member.html.twig', ['form' => $form], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
        }
        $request->getSession()->remove(self::SESSION_KEY);
        $this->addFlash('success', $translator->trans('setup.done', [], 'core'));

        return $this->redirectToRoute('core_login', [], Response::HTTP_SEE_OTHER);
    }
}
