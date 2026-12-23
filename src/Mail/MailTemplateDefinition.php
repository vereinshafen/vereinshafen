<?php

namespace Vereinshafen\Core\Mail;

/** A mail text a module (or the core) brings along; placeholders are written {{name}} in the files. */
final readonly class MailTemplateDefinition
{
    /**
     * @param string       $key          "<module id>.<name>" ("core.<name>"), at most 190 characters
     * @param string       $labelKey     name in the interface, translation key in the domain of the owner
     * @param string       $subjectFile  absolute path of a UTF-8 text file
     * @param string       $bodyFile     absolute path of a UTF-8 file, `.html` is formatted text, any other plain text
     * @param list<string> $placeholders names [a-z][a-z0-9_]*, written {{name}} in the texts
     * @param bool         $confidential the mail carries a login link or another secret; its text never shows on the mail pages
     */
    public function __construct(public string $key, public string $labelKey, public string $subjectFile, public string $bodyFile, public array $placeholders = [], public bool $confidential = false)
    {
    }

    /** A body file ending in `.html` is formatted text; any other is plain text. */
    public function bodyIsHtml(): bool
    {
        return str_ends_with($this->bodyFile, '.html');
    }

    /**
     * What stands between {{ and }} in the text and is not a declared placeholder (also {{Name}} or {{ name }}).
     *
     * @return list<string>
     */
    public function undeclaredIn(string $text): array
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $text, $found);

        return array_values(array_diff(array_unique($found[1]), $this->placeholders));
    }
}
