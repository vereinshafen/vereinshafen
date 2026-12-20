<?php

namespace Vereinshafen\Core\Mail;

/** A mail text a module (or the core) brings along; placeholders are written {{name}} in the files. */
final readonly class MailTemplateDefinition
{
    /**
     * @param string       $key          "<module id>.<name>" ("core.<name>"), at most 190 characters
     * @param string       $labelKey     name in the interface, translation key in the domain of the owner
     * @param string       $subjectFile  absolute path of a UTF-8 text file
     * @param string       $bodyFile     absolute path of a UTF-8 text file
     * @param list<string> $placeholders names [a-z][a-z0-9_]*, written {{name}} in the texts
     */
    public function __construct(public string $key, public string $labelKey, public string $subjectFile, public string $bodyFile, public array $placeholders = [])
    {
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
