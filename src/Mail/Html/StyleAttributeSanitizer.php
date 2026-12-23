<?php

namespace Vereinshafen\Core\Mail\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Keeps only the style properties of the mail editor, with plain values. */
final class StyleAttributeSanitizer implements AttributeSanitizerInterface
{
    private const array PROPERTIES = ['color', 'background-color', 'text-align', 'font-weight', 'font-style', 'text-decoration'];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match('/[\\\\"\'<>{}@]|\/\*|url\s*\(|expression|image-set|var\s*\(/i', $value) === 1) {
            return null;
        }

        $kept = [];
        foreach (explode(';', $value) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            $propertyValue = trim($parts[1]);
            $plain = (string) preg_replace('/\b(?:rgba?)\(\s*[0-9.,%\s]*\)/i', '', $propertyValue);
            if (in_array($property, self::PROPERTIES, true) && $propertyValue !== '' && preg_match('/^[a-z0-9#%.,\s-]*$/i', $plain) === 1) {
                $kept[] = $property . ': ' . $propertyValue . ';';
            }
        }

        return $kept === [] ? null : implode(' ', $kept);
    }
}
