<?php

namespace Vereinshafen\Fixture\Acting;

use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('async')]
final readonly class BookMessage
{
    public const string PURPOSE = 'message';
}
