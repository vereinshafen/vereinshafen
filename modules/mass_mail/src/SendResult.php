<?php

namespace Vereinshafen\MassMail;

enum SendResult
{
    case Sent;
    case NotADraft;
    case NoRecipients;
}
