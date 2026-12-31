<?php

namespace Vereinshafen\Fixture;

use Vereinshafen\Layout\Api\PageSlot;

final class FixtureSlot implements PageSlot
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
