<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Settings\SecretUnreadableException;
use Vereinshafen\Core\Settings\Settings;

#[IsGranted('core.mail.manage')]
final class MailSettingsController extends AbstractController
{
    /** The time limit of the request that sends the test mail. */
    private const int TEST_LIMIT = 300;

    public function __construct(
        private readonly MailSettingsStore $store,
        private readonly MailService $mails,
        private readonly MailSender $sender,
        private readonly MailQuota $quota,
        private readonly Settings $settings,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory,
    ) {
    }

    #[Route('/system/mail/settings', name: 'core_mail_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $form = $this->createForm(MailSettingsType::class, $this->formData());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{host: string, port: int, encryption: MailEncryption, user: string, password: string, from_address: string, from_name: string, verify_certificate: bool, limit_count: int|null, limit_period: MailLimitPeriod, keep_sent_days: int|null} $data */
            $data = $form->getData();
            $this->store->save(
                new MailSettings($data['host'], $data['port'], $data['encryption'], $data['user'], $data['password'], $data['from_address'], $data['from_name'], $data['verify_certificate']),
                $data['password'] === ''
            );
            $this->store->saveLimit($data['limit_count'] === null ? null : new MailLimit($data['limit_count'], $data['limit_period']));
            $this->store->saveKeepSentDays($data['keep_sent_days']);
            $this->addFlash('success', $this->translator->trans('mail.settings.saved', [], 'core'));

            return $this->redirectToRoute('core_mail_settings', [], Response::HTTP_SEE_OTHER);
        }

        return $this->page($form, null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    #[Route('/system/mail/settings/test', name: 'core_mail_test', methods: ['POST'])]
    public function test(Request $request): Response
    {
        if ($this->store->loadWithoutPassword() === null) {
            return $this->redirectToRoute('core_mail_settings', [], Response::HTTP_SEE_OTHER);
        }
        $form = $this->testForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page(null, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $to = new MailAddress((string) $form->get('recipient')->getData());
        } catch (InvalidMailAddressException) {
            $form->get('recipient')->addError(new FormError($this->translator->trans('mail.settings.recipient_invalid', [], 'core')));

            return $this->page(null, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limit = $this->store->limit();
        if ($limit !== null && $this->quota->waitSeconds($limit) !== null) {
            $this->addFlash('warning', $this->translator->trans('mail.settings.test_limit', [], 'core'));

            return $this->redirectToRoute('core_mail_settings', [], Response::HTTP_SEE_OTHER);
        }
        // Waiting for the server counts against the limit of a web request.
        TimeLimit::set(self::TEST_LIMIT);
        $id = $this->mails->sendTemplate('core.test', $to, ['club_name' => $this->clubName()]);
        $state = $this->sender->deliver($id, false);
        if ($state === MailState::Sent) {
            $this->addFlash('success', $this->translator->trans('mail.settings.test_sent', ['%recipient%' => $to->address], 'core'));
        } elseif ($state === MailState::Failed) {
            $reason = (string) $this->entityManager->find(MailMessage::class, $id)?->getError();
            $this->addFlash('danger', $this->translator->trans('mail.settings.test_failed', ['%reason%' => $reason], 'core'));
        } elseif ($state === MailState::Sending) {
            $reason = (string) $this->entityManager->find(MailMessage::class, $id)?->getError();
            $this->addFlash('warning', $this->translator->trans('mail.settings.test_unclear', ['%reason%' => $reason], 'core'));
        } else {
            $this->addFlash('info', $this->translator->trans('mail.settings.test_pending', [], 'core'));
        }

        return $this->redirectToRoute('core_mail_settings', [], Response::HTTP_SEE_OTHER);
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        $stored = $this->store->loadWithoutPassword();
        $limit = $this->store->limit();
        $rest = ['limit_count' => $limit?->count, 'limit_period' => $limit->period ?? MailLimitPeriod::Hour, 'keep_sent_days' => $this->store->keepSentDays()];
        if ($stored === null) {
            return ['host' => '', 'port' => MailSettingsType::DEFAULT_PORT, 'encryption' => MailEncryption::StartTls, 'user' => '', 'password' => '', 'from_address' => '', 'from_name' => $this->clubName(), 'verify_certificate' => true] + $rest;
        }

        return ['host' => $stored->host, 'port' => $stored->port, 'encryption' => $stored->encryption, 'user' => $stored->user, 'password' => '', 'from_address' => $stored->fromAddress, 'from_name' => $stored->fromName, 'verify_certificate' => $stored->verifyCertificate] + $rest;
    }

    /** @return FormInterface<array<string, mixed>> */
    private function testForm(): FormInterface
    {
        $user = $this->getUser();
        $recipient = $user instanceof Admin ? $user->getEmail() : '';

        return $this->formFactory->createNamedBuilder('', FormType::class, ['recipient' => $recipient], ['translation_domain' => 'core', 'csrf_token_id' => 'mail-test'])
            ->add('recipient', EmailType::class, ['label' => 'mail.recipient', 'empty_data' => '', 'constraints' => [new Assert\NotBlank(), new Assert\Email()]])
            ->getForm();
    }

    /**
     * @param FormInterface<array<string, mixed>>|null $settingsForm
     * @param FormInterface<array<string, mixed>>|null $testForm
     */
    private function page(?FormInterface $settingsForm, ?FormInterface $testForm, int $status): Response
    {
        $stored = $this->store->loadWithoutPassword();
        $password = 'none';
        if ($stored !== null && $stored->user !== '') {
            try {
                $password = $this->store->load()?->password === '' ? 'none' : 'stored';
            } catch (SecretUnreadableException) {
                $password = 'unreadable';
            }
        }

        return $this->render('mail/settings.html.twig', [
            'form' => $settingsForm ?? $this->createForm(MailSettingsType::class, $this->formData()),
            'test_form' => $stored === null ? null : ($testForm ?? $this->testForm()),
            'password' => $password,
        ], new Response(null, $status));
    }

    private function clubName(): string
    {
        $name = $this->settings->get('club.name');

        return is_string($name) ? $name : '';
    }
}
