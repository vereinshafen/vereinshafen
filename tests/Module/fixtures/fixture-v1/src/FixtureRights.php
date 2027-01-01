<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\User\Api\RightProviderInterface;
use Vereinshafen\User\Model\Right;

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
}
