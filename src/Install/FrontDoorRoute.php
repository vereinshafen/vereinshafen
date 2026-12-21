<?php

namespace Vereinshafen\Core\Install;

enum FrontDoorRoute
{
    case Maintenance; // <data dir>/emergency/maintenance exists, before every other route
    case Installer;   // no .env, no .env.local.php, no DATABASE_URL in the real environment
    case Schema;      // .env.local.php exists, <data dir>/installed.json does not
    case Update;      // installed.json holds another version than Version::CURRENT: the update page, or its refusal when it is newer
    case ModuleRun;   // path /system/modules/run/<token>, answered before the kernel
    case TakeOver;    // a GET request while a take-over is queued and no process can be started: it advances the run by one step
    case Application; // everything else
}
