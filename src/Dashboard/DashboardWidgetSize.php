<?php

namespace Vereinshafen\Core\Dashboard;

enum DashboardWidgetSize: string
{
    /** Upper row; the widget's HTML brings its column. */
    case Card = 'card';
    /** Lower row; the widget's HTML brings its column. */
    case Box = 'box';
}
