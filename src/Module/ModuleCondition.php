<?php

namespace Vereinshafen\Core\Module;

/** What a module is doing: on, off, off because of a fault, its folder not there, switched on but waiting for a required module, or being taken over. */
enum ModuleCondition: string
{
    case On = 'on';
    case Off = 'off';
    case Faulty = 'faulty';
    case Missing = 'missing';
    case Paused = 'paused';
    case TakingOver = 'taking_over';
}
