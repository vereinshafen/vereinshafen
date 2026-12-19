<?php

namespace Vereinshafen\Core\Module;

/** What a module is doing: on, off, off because of a fault, not installed here, or switched on but waiting for a required module. */
enum ModuleCondition: string
{
    case On = 'on';
    case Off = 'off';
    case Faulty = 'faulty';
    case Missing = 'missing';
    case Paused = 'paused';
}
