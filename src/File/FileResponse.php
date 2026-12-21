<?php

namespace Vereinshafen\Core\File;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A file of the disk as a download. Not a BinaryFileResponse: it calls ignore_user_abort(), which shared hosts disable.
 */
final class FileResponse
{
    public static function attachment(string $path, string $contentType, string $name, string $fallback, bool $deleteAfterSend = false): StreamedResponse
    {
        return new StreamedResponse(static function () use ($path, $deleteAfterSend): void {
            readfile($path);
            if ($deleteAfterSend) {
                @unlink($path);
            }
        }, 200, [
            'Content-Type' => $contentType,
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
