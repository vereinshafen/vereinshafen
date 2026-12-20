<?php

namespace Vereinshafen\Core\Mail;

enum MailState: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
