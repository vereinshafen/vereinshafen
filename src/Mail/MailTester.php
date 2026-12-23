<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Environment\TimeLimit;

/** Sends a test mail at once, tried only once, and says how it went; it counts towards the limit. */
#[Autoconfigure(public: true)]
final readonly class MailTester
{
    /** The time limit of the request that sends the test mail. */
    private const int TIME_LIMIT = 300;

    public function __construct(
        private MailService $mails,
        private MailSender $sender,
        private MailQuota $quota,
        private MailSettingsStore $store,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {
    }

    /** @param list<int> $attachments */
    public function send(MailAddress $to, string $subject, string $htmlBody, array $attachments = [], ?MailFrame $frame = null): TestMailOutcome
    {
        $limit = $this->store->limit();
        if ($limit !== null && $this->quota->waitSeconds($limit) !== null) {
            return new TestMailOutcome('warning', $this->translator->trans('mail.settings.test_limit', [], 'core'));
        }
        // Waiting for the server counts against the limit of a web request.
        TimeLimit::set(self::TIME_LIMIT);
        $id = $this->mails->sendTest($to, $subject, $htmlBody, $attachments, $frame);
        $state = $this->sender->deliver($id, false);
        $reason = fn(): string => (string) $this->entityManager->find(MailMessage::class, $id)?->getError();

        return match ($state) {
            MailState::Sent => new TestMailOutcome('success', $this->translator->trans('mail.settings.test_sent', ['%recipient%' => $to->address], 'core')),
            MailState::Failed => new TestMailOutcome('danger', $this->translator->trans('mail.settings.test_failed', ['%reason%' => $reason()], 'core')),
            MailState::Sending => new TestMailOutcome('warning', $this->translator->trans('mail.settings.test_unclear', ['%reason%' => $reason()], 'core')),
            default => new TestMailOutcome('info', $this->translator->trans('mail.settings.test_pending', [], 'core')),
        };
    }
}
