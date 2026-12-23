<?php

namespace Vereinshafen\Core\Mail\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\UrlAttributeSanitizer;

/** A link target is a safe URL or exactly one placeholder. */
final class UrlOrPlaceholderSanitizer implements AttributeSanitizerInterface
{
    private readonly UrlAttributeSanitizer $urls;

    public function __construct()
    {
        $this->urls = new UrlAttributeSanitizer();
    }

    public function getSupportedElements(): ?array
    {
        return $this->urls->getSupportedElements();
    }

    public function getSupportedAttributes(): ?array
    {
        return $this->urls->getSupportedAttributes();
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($element === 'a' && $attribute === 'href' && preg_match('/^\{\{[a-z][a-z0-9_.]*\}\}$/i', trim($value)) === 1) {
            return trim($value);
        }

        return $this->urls->sanitizeAttribute($element, $attribute, $value, $config);
    }
}
