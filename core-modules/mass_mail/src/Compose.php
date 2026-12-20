<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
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

    public function __construct(
        private readonly FormFactoryInterface $forms,
        private readonly MemberDirectory $members,
        private readonly RecipientFinder $finder,
        private readonly MailingService $mailings,
        private readonly EntityManagerInterface $entities,
        private readonly Security $security,
    ) {
    }

    #[LiveAction]
    public function showAll(): void
    {
        $this->shownAll = true;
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
            $this->security->getUser()?->getUserIdentifier() ?? '',
        );
        $this->dispatchBrowserEvent('mass-mail:confirm');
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
