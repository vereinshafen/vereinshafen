<?php

namespace Vereinshafen\Core\Mail;

enum MailEncryption: string
{
    case None = 'none';
    case StartTls = 'starttls';
    case Tls = 'tls';
}
