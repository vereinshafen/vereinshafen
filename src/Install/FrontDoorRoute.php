<?php

namespace Vereinshafen\Core\Install;

enum FrontDoorRoute
{
    case Maintenance; // <data dir>/emergency/maintenance exists, before every other route
    case Installer;   // no .env, no .env.local.php, no DATABASE_URL in the real environment
    case Schema;      // .env.local.php exists, <data dir>/installed.json does not
    case Application; // everything else
}
