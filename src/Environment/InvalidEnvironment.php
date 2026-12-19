<?php

namespace Vereinshafen\Core\Environment;

final class InvalidEnvironment extends \RuntimeException
{
    public function __construct(public readonly string $variable, string $reason)
    {
        parent::__construct(\sprintf('Environment variable %s: %s', $variable, $reason));
    }
}
