<?php

namespace Vereinshafen\Core\Mail;

use League\HTMLToMarkdown\HtmlConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\UrlAttributeSanitizer;
use Vereinshafen\Core\Mail\Html\StyleAttributeSanitizer;
use Vereinshafen\Core\Mail\Html\UrlOrPlaceholderSanitizer;

/** The one place that makes mail HTML safe, fills placeholders and makes the text part. */
final class MailHtml
{
    private const string PLACEHOLDER = '/\{\{([a-z][a-z0-9_.]*)\}\}/i';

    private ?HtmlSanitizer $sanitizer = null;

    public function sanitize(string $html): string
    {
        return $this->sanitizer()->sanitize($html);
    }

    /**
     * One pass over {{name}}; each value is text. The result is sanitized again.
     *
     * @param array<string, string> $values
     */
    public function fill(string $html, array $values): string
    {
        $filled = (string) preg_replace_callback(
            self::PLACEHOLDER,
            static fn(array $match): string => isset($values[$match[1]])
                ? nl2br(htmlspecialchars($values[$match[1]], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false)
                : $match[0],
            $this->sanitize($html)
        );

        return $this->sanitize($filled);
    }

    /**
     * The names of the placeholders in a text, each one once.
     *
     * @return list<string>
     */
    public static function placeholderNames(string $text): array
    {
        preg_match_all(self::PLACEHOLDER, $text, $found);

        return array_values(array_unique($found[1]));
    }

    /** The text part: the content with links written as "text (address)"; addresses are never escaped. */
    public function toText(string $html): string
    {
        $converter = new HtmlConverter([
            'strip_tags' => true,
            'hard_break' => true,
            'header_style' => 'atx',
            'use_autolinks' => false,
            'remove_nodes' => 'script style',
        ]);
        $text = html_entity_decode($converter->convert($this->sanitize($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/\\\\([\\\\*_\[\]|#`~<>=&-])/', '$1', $text);
        $text = (string) preg_replace_callback(
            '/\[([^\]\n]*)\]\(([^()\s]*(?:\([^()\s]*\)[^()\s]*)*)(?: "[^"\n]*")?\)/',
            static function (array $match): string {
                $address = str_replace(['%2A', '%5F'], ['*', '_'], $match[2]);

                return $match[1] === $address || $match[1] === '' ? $address : $match[1] . ' (' . $address . ')';
            },
            $text
        );

        $text = (string) preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);

        return trim(str_replace("\u{a0}", ' ', $text));
    }

    /** Plain text as HTML: escaped, blank lines separate paragraphs, single line breaks become <br>. */
    public static function fromText(string $text): string
    {
        $paragraphs = [];
        foreach (preg_split('/(?:\r?\n){2,}/', trim(str_replace("\r\n", "\n", $text))) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $paragraphs[] = '<p>' . nl2br(htmlspecialchars(trim($paragraph, "\r\n"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>';
            }
        }

        return implode('', $paragraphs);
    }

    /**
     * Placeholders that are not declared and broken ones ("{{ name }}", "{{" without "}}").
     *
     * @param list<string> $declared
     *
     * @return list<string>
     */
    public static function placeholderProblems(string $html, array $declared): array
    {
        $problems = [];
        $rest = (string) preg_replace_callback(
            '/\{\{(.*?)\}\}/s',
            static function (array $match) use ($declared, &$problems): string {
                $valid = preg_match('/^[a-z][a-z0-9_.]*$/i', $match[1]) === 1;
                if (($valid && !in_array($match[1], $declared, true)) || !$valid) {
                    $problems[] = $match[0];
                }

                return '';
            },
            $html
        );
        if (str_contains($rest, '{{') || str_contains($rest, '}}')) {
            $problems[] = str_contains($rest, '{{') ? '{{' : '}}';
        }

        return array_values(array_unique($problems));
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig())->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])->allowMediaSchemes([])->dropElement('img')
            ->dropAttribute('class', '*')->dropAttribute('id', '*')->allowAttribute('style', '*')
            ->withAttributeSanitizer(new StyleAttributeSanitizer())->withMaxInputLength(-1);
        foreach ($config->getAttributeSanitizers() as $sanitizer) {
            if ($sanitizer instanceof UrlAttributeSanitizer) {
                $config = $config->withoutAttributeSanitizer($sanitizer);
            }
        }

        return $this->sanitizer = new HtmlSanitizer($config->withAttributeSanitizer(new UrlOrPlaceholderSanitizer()));
    }
}
