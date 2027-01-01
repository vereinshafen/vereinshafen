<?php

namespace Vereinshafen\User\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Vereinshafen\User\Repository\UserRepository;

#[AsCommand(name: 'app:admin:email', description: 'Sets a new e-mail address for the administrator')]
final class AdministratorEmailCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator
    ) {
        parent::__construct();
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The new e-mail address')] string $email): int
    {
        $administrator = $this->users->administrator();
        if ($administrator === null) {
            $io->writeln('Es gibt noch keinen Administrator.');

            return Command::FAILURE;
        }

        $administrator->setEmail($email);
        $violations = $this->validator->validate($administrator);
        if (count($violations) > 0) {
            $io->writeln($violations->get(0)->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();
        $io->writeln('Die E-Mail-Adresse des Administrators ist geändert.');

        return Command::SUCCESS;
    }
}
