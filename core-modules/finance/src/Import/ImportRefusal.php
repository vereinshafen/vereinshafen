<?php

namespace Vereinshafen\Finance\Import;

enum ImportRefusal: string
{
    case NotRecognised = 'not_recognised';
    case OtherAccount = 'other_account';
    case WrongKind = 'wrong_kind';
    case ArchiveTooLarge = 'archive_too_large';
    case NotImportable = 'not_importable';
}
