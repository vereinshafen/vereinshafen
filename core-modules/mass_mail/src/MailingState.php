<?php

namespace Vereinshafen\MassMail;

enum MailingState: string
{
    case Draft = 'draft';
    case Sending = 'sending';
    case Done = 'done';
    case Stopped = 'stopped';
}
