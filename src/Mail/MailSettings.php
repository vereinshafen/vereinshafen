<?php

namespace Vereinshafen\Core\Mail;

use SensitiveParameter;

final readonly class MailSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public MailEncryption $encryption,
        public string $user,
        #[SensitiveParameter]
        public string $password,
        public string $fromAddress,
        public string $fromName,
        public bool $verifyCertificate = true,
    ) {
    }
}
