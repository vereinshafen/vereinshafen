<?php

namespace Vereinshafen\Core\Dashboard;

final readonly class RenderedWidget
{
    public function __construct(public DashboardWidgetInterface $widget, public string $html)
    {
    }
}
