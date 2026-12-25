<?php

namespace Vereinshafen\Fixture\Acting;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class BookHandler
{
    public function __construct(private Booker $booker)
    {
    }

    public function __invoke(BookMessage $message): void
    {
        $this->booker->book(BookMessage::PURPOSE);
    }
}
