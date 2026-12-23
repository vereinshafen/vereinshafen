<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Twig\Environment;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\Settings\Settings;

/** Puts the content of a mail into the frame: HTML part with the logo inline, text part with head and foot. */
#[Autoconfigure(public: true)]
final readonly class MailComposer
{
    private const string LOGO_ID = 'logo@vereinshafen';

    public function __construct(
        private MailFrameStore $frames,
        private FileStorage $files,
        private MailHtml $mailHtml,
        private Settings $settings,
        private Environment $twig,
    ) {
    }

    /**
     * @param string $html the content, sanitized here again
     * @param string $text the text part of the content
     */
    public function compose(Email $email, string $html, string $text, ?MailFrame $frame = null): Email
    {
        $logo = $this->logo();
        if ($logo !== null) {
            $email->addPart($logo);
        }

        return $email->text($this->text($text, $frame))->html($this->html($html, $frame, $logo === null ? null : 'cid:' . self::LOGO_ID));
    }

    /** The finished HTML; $logoSrc is the address of the logo in the img element, null for no logo. */
    public function html(string $content, ?MailFrame $frame, ?string $logoSrc): string
    {
        $frame ??= $this->frames->frame();
        $head = $this->mailHtml->sanitize($frame->head);
        $foot = $this->mailHtml->sanitize($frame->foot);

        return $this->twig->render('mail/frame.html.twig', [
            'logo' => $logoSrc,
            'head' => $head,
            'foot' => $foot,
            'name' => $logoSrc === null && $frame->isEmpty() ? (string) $this->settings->get('club.name', '') : '',
            'content' => $this->mailHtml->sanitize($content),
        ]);
    }

    public function text(string $content, ?MailFrame $frame): string
    {
        $frame ??= $this->frames->frame();
        $parts = [$this->mailHtml->toText($frame->head), trim($content), $this->mailHtml->toText($frame->foot)];
        if ($this->frames->logo() === null && $frame->isEmpty()) {
            array_unshift($parts, (string) $this->settings->get('club.name', ''));
        }

        return implode("\n\n", array_filter($parts, static fn(string $part): bool => trim($part) !== ''));
    }

    /** The saved logo as a data URL for the preview, null for none. */
    public function logoDataUrl(): ?string
    {
        $logo = $this->logo();

        return $logo === null ? null : 'data:' . $logo->getMediaType() . '/' . $logo->getMediaSubtype() . ';base64,' . base64_encode($logo->getBody());
    }

    private function logo(): ?DataPart
    {
        $file = $this->frames->logo();
        if ($file === null) {
            return null;
        }
        try {
            $stream = $this->files->open((int) $file->getId());
        } catch (FileUnavailableException) {
            return null;
        }
        $bytes = (string) stream_get_contents($stream);
        fclose($stream);

        return (new DataPart($bytes, $file->getOriginalName(), $file->getMimeType()))->asInline()->setContentId(self::LOGO_ID);
    }
}
