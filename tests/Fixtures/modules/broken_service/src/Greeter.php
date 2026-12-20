<?php

namespace Vereinshafen\Fixture\BrokenService;

/** Its service definition refers to a service that does not exist. */
final class Greeter
{
    public function __construct(public readonly object $missing)
    {
    }
}
