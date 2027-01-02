<?php

namespace Vereinshafen\User\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Vereinshafen\User\Repository\UserRepository;
use Vereinshafen\User\Validator\NewPasswordConstraint;

#[AsCommand(name: 'app:admin:password', description: 'Sets a new password for the administrator')]
final class AdministratorPasswordCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $hasher
    ) {
        parent::__construct();
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $administrator = $this->users->administrator();
        if ($administrator === null) {
            $io->writeln('Es gibt noch keinen Administrator.');

            return Command::FAILURE;
        }

        $password = (string) $io->askHidden('Neues Passwort');
        $violations = $this->validator->validate($password, new NewPasswordConstraint());
        if (count($violations) > 0) {
            $io->writeln($violations->get(0)->getMessage());

            return Command::FAILURE;
        }

        $administrator->setPassword($this->hasher->hashPassword($administrator, $password));
        $this->entityManager->flush();
        $io->writeln('Das Passwort des Administrators ist geändert.');

        return Command::SUCCESS;
    }
}
