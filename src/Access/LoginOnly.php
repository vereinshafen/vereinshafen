<?php

namespace Vereinshafen\Core\Access;

/** A Live Component that checks the right of what it shows itself (SEC-06). */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class LoginOnly
{
}
