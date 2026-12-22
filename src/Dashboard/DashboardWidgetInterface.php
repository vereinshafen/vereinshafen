<?php

namespace Vereinshafen\Core\Dashboard;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** A part of the dashboard a module brings (UI-09). */
#[AutoconfigureTag('vereinshafen.dashboard_widget')]
interface DashboardWidgetInterface
{
    /** '<module id>.<name>', stable; stored in core__dashboard_layout. */
    public function key(): string;

    /** The translated name in the selection "Widget hinzufügen". */
    public function label(): string;

    public function size(): DashboardWidgetSize;

    public function inDefaultSet(): bool;

    /** Higher comes first among the default widgets without a row. */
    public function defaultOrder(): int;

    /** The HTML; '' when the current principal lacks the right for what it shows (then neither shown nor offered). */
    public function render(): string;
}
