<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Security\AdministratorContact;
use Vereinshafen\Core\Security\NoAdministratorException;

/** The mail to the administrator when a take-over fails: once per version of a module. */
#[Autoconfigure(public: true)]
final readonly class TakeOverMail
{
    public function __construct(
        private MailService $mails,
        private AdministratorContact $contact,
        private ModuleSourceInterface $source,
        private ModuleTexts $texts,
        private TranslatorInterface $translator,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private SystemScope $scope,
    ) {
    }

    /**
     * A switched-on module whose changed folder fails in the update: held and faulty, the administrator told once per version.
     *
     * @return ModuleState the state with the module held and faulty
     */
    public function hold(ModuleState $state, string $id, string $message): ModuleState
    {
        $entry = $state->modules[$id];
        $state = $state->with($entry->asHeldFaulty($message));
        try {
            return $this->notify($state, $id, $entry->installedVersion, $message);
        } catch (Throwable) {
            return $state; // the mail is tried again with the next failure
        }
    }

    /** @return ModuleState the state with `notified` of the module set when a mail was queued */
    public function notify(ModuleState $state, string $id, string $version, string $message): ModuleState
    {
        $entry = $state->modules[$id] ?? null;
        if ($entry === null || $entry->notified === $version) {
            return $state;
        }
        try {
            $to = $this->contact->address();
        } catch (NoAdministratorException) {
            return $state;
        }

        $name = $this->texts->of($entry, ($this->source->packages($state)[$entry->package] ?? null)?->path)[0];
        $values = ['%name%' => $name, '%version%' => $version, '%message%' => $message];
        $this->scope->run(fn() => $this->mails->send(
            $to,
            $this->translator->trans('module.takeover_mail.subject', $values, 'core'),
            $this->translator->trans('module.takeover_mail.body', $values, 'core'),
        ));

        return $state->with($entry->notifiedFor($version));
    }
}
