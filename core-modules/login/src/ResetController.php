<?php

namespace Vereinshafen\Login;

use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Members\Member\MemberDirectory;

/** "Passwort vergessen": mails a link to a member who may log in; the page never reveals whether it did. */
final class ResetController extends AbstractController
{
    public function __construct(
        private readonly LoginTokens $tokens,
        private readonly LoginAccess $access,
        private readonly MemberDirectory $directory,
        private readonly MailService $mail,
        private readonly EntityManagerInterface $entityManager,
        private readonly RateLimiterFactoryInterface $loginResetLimiter,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $appUrl,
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
            $this->send(trim($data['email']));
            $sent = true;
        }

        return $this->render('@Login/reset/forgotten.html.twig', ['form' => $form, 'sent' => $sent]);
    }

    #[Route('/reset/{token}', name: 'login_reset', requirements: ['token' => '[A-Za-z0-9_\-]+'], methods: ['GET', 'POST'], options: ['public' => true])]
    public function reset(string $token, Request $request): Response
    {
        if ($this->tokens->memberOf($token, TokenPurpose::Reset) === null) {
            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }
        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{password: string} $data */
            $data = $form->getData();
            if ($this->tokens->redeem($token, TokenPurpose::Reset, $data['password'])) {
                $this->addFlash('success', $this->translator->trans('invitation.done', [], 'login'));

                return $this->redirectToRoute('core_login', [], 303);
            }

            return $this->render('@Login/invitation/set.html.twig', ['form' => null], new Response(null, Response::HTTP_GONE));
        }

        return $this->render('@Login/invitation/set.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function send(string $address): void
    {
        if (!$this->loginResetLimiter->create(mb_strtolower($address))->consume()->isAccepted()) {
            return;
        }
        $member = $this->directory->byEmail($address);
        if ($member === null || !$this->access->mayLogIn($member) || $this->isAdministrators($address)) {
            return;
        }
        $token = $this->tokens->issue($member->id, TokenPurpose::Reset);
        $link = rtrim($this->appUrl, '/') . $this->urls->generate('login_reset', ['token' => $token]);
        $until = $this->clock->now()->modify(TokenPurpose::Reset->lifetime())->setTimezone(new DateTimeZone('Europe/Berlin'));
        $name = trim($member->firstName . ' ' . $member->lastName);
        $this->mail->sendTemplate('login.reset', new MailAddress((string) $member->email, $name), [
            'name' => $name,
            'link' => $link,
            'valid_until' => $until->format('d.m.Y H:i'),
        ]);
    }

    private function isAdministrators(string $address): bool
    {
        $admin = $this->entityManager->getRepository(Admin::class)->findOneBy([]);

        return $admin !== null && mb_strtolower(trim($admin->getEmail())) === mb_strtolower($address);
    }
}
