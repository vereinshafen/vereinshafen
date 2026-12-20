<?php

namespace Vereinshafen\Finance\Log;

enum LogAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Split = 'split';
    case TransferMarked = 'transfer_marked';
    case TransferUnmarked = 'transfer_unmarked';
    case ReceiptAttached = 'receipt_attached';
    case ReceiptRemoved = 'receipt_removed';
    case Imported = 'imported';
}
