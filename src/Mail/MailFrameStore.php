<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Settings\Settings;

/** The saved frame of every mail: head and foot in the settings, the logo in the file storage. */
#[Autoconfigure(public: true)]
final readonly class MailFrameStore
{
    public const int LOGO_BYTES = 200 * 1024;
    private const array LOGO_TYPES = ['image/png', 'image/jpeg'];
    private const string OWNER = 'core';

    public function __construct(
        private Settings $settings,
        private MailHtml $html,
        private FileStorage $files,
        private Actor $actor,
    ) {
    }

    public function frame(): MailFrame
    {
        return new MailFrame((string) $this->settings->get('mail.frame_head', ''), (string) $this->settings->get('mail.frame_foot', ''));
    }

    /** The texts are sanitized; the logo stays as it is. */
    public function save(MailFrame $frame): void
    {
        $this->actor->require('core.mail.manage');
        $this->settings->set('mail.frame_head', $this->html->sanitize($frame->head));
        $this->settings->set('mail.frame_foot', $this->html->sanitize($frame->foot));
    }

    public function logo(): ?StoredFile
    {
        $id = $this->settings->get('mail.frame_logo');
        if (!is_int($id)) {
            return null;
        }
        try {
            return $this->files->get($id);
        } catch (FileUnavailableException) {
            return null;
        }
    }

    /** @throws InvalidLogoException not PNG or JPEG, or larger than LOGO_BYTES */
    public function saveLogo(UploadedFile $upload): StoredFile
    {
        $this->actor->require('core.mail.manage');
        $size = (int) $upload->getSize();
        if ($size > self::LOGO_BYTES) {
            throw new InvalidLogoException(sprintf('The logo is larger than %d KB.', self::LOGO_BYTES / 1024));
        }
        if (!in_array(MimeTypes::getDefault()->guessMimeType($upload->getPathname()), self::LOGO_TYPES, true)) {
            throw new InvalidLogoException('The logo is neither PNG nor JPEG.');
        }
        $previous = $this->logo();
        $file = $this->files->store(self::OWNER, $upload);
        $this->settings->set('mail.frame_logo', $file->getId());
        if ($previous !== null) {
            $this->files->delete((int) $previous->getId());
        }

        return $file;
    }

    public function removeLogo(): void
    {
        $this->actor->require('core.mail.manage');
        $previous = $this->logo();
        $this->settings->set('mail.frame_logo', null);
        if ($previous !== null) {
            $this->files->delete((int) $previous->getId());
        }
    }
}
