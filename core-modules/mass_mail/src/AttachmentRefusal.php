<?php

namespace Vereinshafen\MassMail;

/** Why a file was not attached; too_large: over the size of a mailing together, or over the limit of the server. */
enum AttachmentRefusal: string
{
    case Empty = 'empty';
    case TooLarge = 'too_large';
    case TooMany = 'too_many';
    case NotADraft = 'not_a_draft';
    case Failed = 'failed';
}
