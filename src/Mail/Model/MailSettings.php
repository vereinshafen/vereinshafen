<?php

namespace Vereinshafen\Mail\Model;

use Symfony\Component\Validator\Constraints as Assert;

/** The SMTP settings as the form edits them; the rules for input stand here. */
final class MailSettings
{
    #[Assert\NotBlank]
    public ?string $host = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 65535)]
    public ?int $port = 587;

    public ?string $username = null;

    /** Empty when the form is shown; saving an empty password keeps the stored one. */
    public ?string $password = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    public ?string $sender = null;

    public bool $verifyCertificate = true;
}
