<?php

namespace Vereinshafen\Mail\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Mail\Mailer;

#[AsCommand(name: 'app:mail:test', description: 'Sends a test mail and says whether it was sent')]
final class MailTestCommand extends Command
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct();
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The address to send the test mail to')] string $address): int
    {
        $result = $this->mailer->send(
            $address,
            $this->translator->trans('mail.test.subject'),
            $this->translator->trans('mail.test.text')
        );

        if ($result->sent) {
            $io->writeln('Die Testmail an ' . $address . ' ist verschickt.');

            return Command::SUCCESS;
        }

        $io->writeln('Die Testmail an ' . $address . ' wurde nicht verschickt: ' . $result->reason);

        return Command::FAILURE;
    }
}
