<?php

namespace Vereinshafen\Example;

use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vereinshafen:example:notes', description: 'Lists the notes of the example module, newest first')]
final class ListNotesCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $notes = $this->entityManager->getRepository(Note::class)->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
        $rows = array_map(
            static fn(Note $note): array => [$note->getCreatedAt()->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i'), OutputFormatter::escape($note->getText())],
            $notes,
        );
        (new SymfonyStyle($input, $output))->table(['Created', 'Note'], $rows);

        return Command::SUCCESS;
    }
}
