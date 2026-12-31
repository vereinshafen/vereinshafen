<?php

namespace Vereinshafen\Fixture;

use Vereinshafen\Layout\Api\PageSlot;

final class FixturePageSlot implements PageSlot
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
