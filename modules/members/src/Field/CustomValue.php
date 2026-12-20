<?php

namespace Vereinshafen\Members\Field;

use DateTimeImmutable;

final readonly class CustomValue
{
    public function __construct(public FieldType $type, public string|bool|DateTimeImmutable|null $value)
    {
    }
}
