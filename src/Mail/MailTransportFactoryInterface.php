<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mailer\Transport\TransportInterface;

interface MailTransportFactoryInterface
{
    public function create(MailSettings $settings): TransportInterface;
}
