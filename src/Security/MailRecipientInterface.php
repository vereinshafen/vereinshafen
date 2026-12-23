<?php

namespace Vereinshafen\Core\Security;

/** A principal that has an e-mail address the application can write to. */
interface MailRecipientInterface
{
    public function mailAddress(): ?string;
}
