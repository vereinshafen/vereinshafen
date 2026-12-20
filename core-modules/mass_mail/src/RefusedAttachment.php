<?php

namespace Vereinshafen\MassMail;

final readonly class RefusedAttachment
{
    public function __construct(public string $name, public AttachmentRefusal $reason)
    {
    }
}
