<?php

namespace Vereinshafen\Core\File;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Vereinshafen\Core\Environment\TimeLimit;

/** The download of a stored file, always as an attachment; the rights check is the caller's. */
#[Autoconfigure(public: true)]
final readonly class FileDownload
{
    public function __construct(private FileStorage $storage)
    {
    }

    /** @throws FileUnavailableException */
    public function response(int $id): StreamedResponse
    {
        $file = $this->storage->get($id);
        $stream = $this->storage->open($id);
        $name = $file->getOriginalName();
        $fallback = (string) preg_replace('~[^\x20-\x7e]|%~u', '_', $name);

        return new StreamedResponse(static function () use ($stream): void {
            TimeLimit::set(0);
            while (!feof($stream)) {
                echo (string) fread($stream, 65536);
                flush();
            }
            fclose($stream);
        }, 200, [
            'Content-Type' => $file->getMimeType(),
            'Content-Length' => (string) $file->getSize(),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
