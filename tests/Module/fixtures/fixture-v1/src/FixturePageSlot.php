<?php

namespace Vereinshafen\Fixture;

use Vereinshafen\Layout\Api\PageSlotInterface;

final class FixturePageSlot implements PageSlotInterface
{
    public function slot(): string
    {
        return 'fixture';
    }

    public function html(): string
    {
        return '<p class="fixture-slot">Block auf der <strong>Testseite</strong></p>';
    }
}
