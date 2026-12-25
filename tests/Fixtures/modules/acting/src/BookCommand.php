<?php

namespace Vereinshafen\Fixture\Acting;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('vereinshafen:acting:book', 'Books one euro on the oldest account.')]
final class BookCommand extends Command
{
    public const string PURPOSE = 'command';

    public function __construct(private readonly Booker $booker)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $booking = $this->booker->book(self::PURPOSE);
        if ($booking === null) {
            $output->writeln('There is no account.');

            return Command::FAILURE;
        }
        $output->writeln('Booked ' . $booking->getId());

        return Command::SUCCESS;
    }
}
