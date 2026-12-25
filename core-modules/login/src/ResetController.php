<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;

/** "Passwort vergessen": mails a link to a member who may log in; the page never reveals whether it did. */
final class ResetController extends AbstractController
{
    public function __construct(
        private readonly LoginTokens $tokens,
        private readonly LoginLinks $links,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
    ) {
    }

    #[Route('/forgotten', name: 'login_forgotten', methods: ['GET', 'POST'], options: ['public' => true])]
    public function forgotten(Request $request): Response
    {
        $form = $this->createFormBuilder()
            ->add('email', EmailType::class, ['label' => 'reset.email', 'translation_domain' => 'login', 'attr' => ['autocomplete' => 'email'], 'constraints' => [new Assert\NotBlank()]])
            ->getForm();
        $form->handleRequest($request);
        $sent = false;
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string} $data */
            $data = $form->getData();
            $this->scope->run(fn() => $this->links->sendReset(trim($data['email']), (string) $request->getClientIp()));
            $sent = true;
        }

        return $this->render('@Login/reset/forgotten.html.twig', ['form' => $form, 'sent' => $sent]);
    }

    #[Route('/reset/{token}', name: 'login_reset', requirements: ['token' => '[A-Za-z0-9_\-]+'], methods: ['GET', 'POST'], options: ['public' => true])]
    public function reset(string $token, Request $request): Response
    {
        $purpose = match (true) {
            $this->tokens->memberOf($token, TokenPurpose::Reset) !== null => TokenPurpose::Reset,
            $this->tokens->memberOf($token, TokenPurpose::AdminReset) !== null => TokenPurpose::AdminReset,
            default => null,
        };
        if ($purpose === null) {
            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }
        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{password: string} $data */
            $data = $form->getData();
            if ($this->scope->run(fn() => $this->tokens->redeem($token, $purpose, $data['password']))) {
                $this->addFlash('success', $this->translator->trans('invitation.done', [], 'login'));

                return $this->redirectToRoute('core_login', [], 303);
            }

            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }

        return $this->render('@Login/invitation/set.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
