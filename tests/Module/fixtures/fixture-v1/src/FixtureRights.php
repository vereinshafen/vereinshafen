<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

final class FixtureRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [
            new Right(
                'fixture.notes',
                new TranslatableMessage('right.notes', domain: 'fixture'),
                new TranslatableMessage('right.notes_help', domain: 'fixture')
            )
        ];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('card.title', domain: 'fixture');
    }
}
