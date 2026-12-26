<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\File\UploadFolder;
use Vereinshafen\Core\Mail\InvalidMailAddressException;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailTester;
use Vereinshafen\Core\Mail\TestMailOutcome;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberView;

/** The form of a mass mail with the live preview of its recipients. */
#[IsGranted(MassMailModule::SEND)]
#[AsLiveComponent('MassMail:Compose', template: '@MassMail/compose.html.twig')]
final class Compose
{
    use ComponentToolsTrait;
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    private const int PREVIEW = 5;

    /** The draft this form continues; set by confirm() once there is one. */
    #[LiveProp]
    public ?int $draftId = null;

    #[LiveProp]
    public bool $shownAll = false;

    /** The finished mail of the last "Vorschau aktualisieren". */
    #[LiveProp]
    public ?string $previewHtml = null;

    /** Where the test mail goes; the own address at first. */
    #[LiveProp(writable: true)]
    public string $testRecipient = '';

    /** What the last test mail came to; shown with the response of that request only. */
    public ?TestMailOutcome $testOutcome = null;

    /**
     * What the last upload refused; shown with the response of that request only.
     *
     * @var list<RefusedAttachment>
     */
    public array $refused = [];

    public function __construct(
        private readonly FormFactoryInterface $forms,
        private readonly MemberDirectory $members,
        private readonly RecipientFinder $finder,
        private readonly MailingService $mailings,
        private readonly EntityManagerInterface $entities,
        private readonly MailingAttachments $attachments,
        Security $security,
        private readonly MailService $mail,
        private readonly MailTester $tester,
        private readonly TranslatorInterface $translator,
        private readonly UploadFolder $uploads,
    ) {
        $user = $security->getUser();
        $this->testRecipient = $user instanceof Admin ? $user->getEmail() : '';
    }

    #[LiveAction]
    public function showAll(): void
    {
        $this->shownAll = true;
    }

    /** Builds the preview of the unsaved form. */
    #[LiveAction]
    public function preview(): void
    {
        $this->previewHtml = $this->mail->preview((string) ($this->formValues['subject'] ?? ''), (string) ($this->formValues['body'] ?? ''));
    }

    /** Sends the unsaved text with the files of the draft to the address typed in; nothing is saved. */
    #[LiveAction]
    public function sendTest(): void
    {
        try {
            $to = new MailAddress($this->testRecipient);
        } catch (InvalidMailAddressException) {
            $this->testOutcome = new TestMailOutcome('danger', $this->translator->trans('mail.settings.recipient_invalid', [], 'core'));

            return;
        }
        $files = array_map(static fn(StoredFile $file): int => (int) $file->getId(), $this->getAttached());
        $this->testOutcome = $this->tester->send($to, (string) ($this->formValues['subject'] ?? ''), (string) ($this->formValues['body'] ?? ''), $files);
    }

    /** Saves the draft and asks the page for the confirmation; an invalid form answers 422. */
    #[LiveAction]
    public function confirm(): void
    {
        $this->submitForm();
        $data = $this->getForm()->getData();
        $this->draftId = $this->mailings->saveDraft(
            $this->draftId,
            (string) $data['subject'],
            (string) $data['body'],
            MailingType::selectionOf($data),
        );
        $this->dispatchBrowserEvent('mass-mail:confirm');
    }

    /**
     * Saves the text typed so far as a draft and attaches the files; the form is not validated.
     * The files come from the queue of the Stimulus controller (key "attachments", always a list).
     */
    #[LiveAction]
    public function upload(Request $request): void
    {
        /** @var list<UploadedFile> $files */
        $files = array_values($request->files->all('attachments'));
        if ($files === []) {
            return;
        }
        $values = $this->formValues;
        $id = $this->mailings->keepDraft(
            $this->draftId,
            mb_substr((string) ($values['subject'] ?? ''), 0, 255),
            (string) ($values['body'] ?? ''),
            MailingType::selectionOf($values),
        );
        if ($id === null) {
            // Sent in the meantime: no second draft appears.
            $this->refused = array_map(static fn(UploadedFile $file): RefusedAttachment => new RefusedAttachment($file->getClientOriginalName(), AttachmentRefusal::NotADraft), $files);

            return;
        }
        $this->draftId = $id;
        /** @var array<int, RefusedAttachment> $refused by the position of the file */
        $refused = [];
        /** @var array<int, string> $placed */
        $placed = [];
        try {
            foreach ($files as $position => $file) {
                if ($file->getError() === UPLOAD_ERR_INI_SIZE) {
                    $refused[$position] = new RefusedAttachment($file->getClientOriginalName(), AttachmentRefusal::TooLarge);
                } elseif (!$file->isValid()) {
                    $refused[$position] = new RefusedAttachment($file->getClientOriginalName(), AttachmentRefusal::Failed);
                } else {
                    $placed[$position] = $this->uploads->place($file);
                }
            }
            // The refusals of attach() come in the order of the paths.
            $answers = $this->attachments->attach($id, array_values($placed));
            foreach ($placed as $position => $path) {
                if (isset($answers[0]) && $answers[0]->name === basename($path)) {
                    $refused[$position] = array_shift($answers);
                }
            }
        } finally {
            foreach ($placed as $path) {
                $this->uploads->remove($path);
            }
        }
        ksort($refused);
        $this->refused = array_values($refused);
    }

    #[LiveAction]
    public function detach(#[LiveArg] int $file): void
    {
        if ($this->draftId !== null) {
            $this->attachments->detach($this->draftId, $file);
        }
    }

    /** @return list<StoredFile> */
    public function getAttached(): array
    {
        return $this->draftId === null ? [] : $this->attachments->of($this->draftId);
    }

    /** The limit per file in bytes: the smaller one of the mailing and the server. */
    public function getFileLimit(): int
    {
        $server = UploadedFile::getMaxFilesize();

        return $server < 1 ? MailingAttachments::MAX_BYTES : (int) min(MailingAttachments::MAX_BYTES, $server);
    }

    /** @return list<MemberView> */
    public function getShown(): array
    {
        $reachable = $this->getRecipients()->reachable;

        return $this->shownAll ? $reachable : array_slice($reachable, 0, self::PREVIEW);
    }

    public function getRecipients(): RecipientSet
    {
        return $this->finder->find(MailingType::selectionOf($this->formValues));
    }

    public function getNothingTicked(): bool
    {
        $selection = MailingType::selectionOf($this->formValues);

        return !$selection->all && $selection->statusIds === [] && $selection->rankIds === [];
    }

    /** @return FormInterface<mixed> */
    protected function instantiateForm(): FormInterface
    {
        $mailing = $this->draftId === null ? null : $this->entities->find(Mailing::class, $this->draftId);
        if ($mailing instanceof Mailing && $mailing->getState() === MailingState::Draft) {
            $selection = $mailing->getSelection();
            $data = ['subject' => $mailing->getSubject(), 'body' => $mailing->getBody(), 'who' => $selection->all ? 'all' : 'selection', 'status' => $selection->statusIds, 'rank' => $selection->rankIds];
        } else {
            $data = ['subject' => null, 'body' => null, 'who' => 'all', 'status' => [], 'rank' => []];
        }

        return $this->forms->create(MailingType::class, $data, ['statuses' => $this->members->statuses(), 'ranks' => $this->members->ranks()]);
    }
}
