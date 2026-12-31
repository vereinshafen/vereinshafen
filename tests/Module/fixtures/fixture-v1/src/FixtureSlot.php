<?php

namespace Vereinshafen\Fixture;

use Vereinshafen\Layout\Api\PageSlotInterface;

final class FixtureSlot implements PageSlotInterface
{
    public function slot(): string
    {
        return 'dashboard';
    }

    public function html(): string
    {
        return '<p class="fixture-slot">Block des <strong>Testmoduls</strong></p>';
    }
}
