<?php

namespace Vereinshafen\Finance\Intake;

/** A part of an incoming booking; the hint `fee` becomes the expense category "Gebühren" when it exists and is not archived. */
final readonly class IncomingPart
{
    public function __construct(public int $amountCents, public ?string $categoryHint = null)
    {
    }
}
