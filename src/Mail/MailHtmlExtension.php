<?php

namespace Vereinshafen\Core\Mail;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/** The filter `mail_html`: mail HTML, sanitized, safe for output. */
final class MailHtmlExtension extends AbstractExtension
{
    public function __construct(private readonly MailHtml $mailHtml)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('mail_html', fn(string $html): string => $this->mailHtml->sanitize($html), ['is_safe' => ['html']])];
    }
}
