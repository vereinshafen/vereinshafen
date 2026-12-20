<?php

namespace Vereinshafen\MassMail;

enum RecipientState: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case NoAddress = 'no_address';
    case Unclear = 'unclear';
    case Unsent = 'unsent';
}
