<?php

namespace Vereinshafen\Core\Tests\Support;

use ReflectionClass;
use ReflectionMethod;

/**
 * Reads the chapter "Dienste zum Schreiben" of the developer handbook (DOC-10, DOC-11) and compares it with the code:
 * each level-3 subsection holds a table `| Dienst | Methoden | Prüft selbst |` with one row per service, the class
 * backticked relative to `Vereinshafen\`, every public method backticked as `name()`.
 */
final class ServiceChapter
{
    public const string HEADING = 'Dienste zum Schreiben';

    /** @var list<string> the header of the table of each subsection */
    private const array HEADER = ['Dienst', 'Methoden', 'Prüft selbst'];

    /** The text from "## Dienste zum Schreiben" up to the next level-2 heading; '' when missing. */
    public static function cut(string $handbook): string
    {
        $lines = explode("\n", $handbook);
        $taken = [];
        $inside = false;
        $fenced = false;
        foreach ($lines as $line) {
            $isFence = preg_match('/^\s*(```|~~~)/', $line) === 1;
            if (!$fenced && preg_match('/^##[ \t]+(.*?)[ \t]*(\{[^}\n]*\})?[ \t]*$/u', $line, $match) === 1) {
                if ($inside) {
                    break;
                }
                $inside = $match[1] === self::HEADING;
            }
            if ($inside) {
                $taken[] = $line;
            }
            if ($isFence) {
                $fenced = !$fenced;
            }
        }

        return implode("\n", $taken);
    }

    /**
     * One plain English line per finding: a class the application lacks, a named method the class lacks,
     * a public method the row does not name, a row without "Prüft selbst", a subject of $subjects without a
     * subsection or without a service row.
     *
     * @param list<string> $subjects level-3 heading texts
     *
     * @return list<string>
     */
    public static function findings(string $chapter, array $subjects): array
    {
        $findings = [];
        $sections = self::subsections($chapter);

        foreach ($subjects as $subject) {
            if (!array_key_exists($subject, $sections)) {
                $findings[] = sprintf('The chapter has no subsection "%s".', $subject);
            } elseif (self::rows($sections[$subject]) === []) {
                $findings[] = sprintf('The subsection "%s" has no service row.', $subject);
            }
        }

        foreach ($sections as $heading => $body) {
            foreach (self::rows($body) as $cells) {
                $line = '| ' . implode(' | ', $cells) . ' |';
                if (count($cells) !== 3) {
                    $findings[] = sprintf('A row in "%s" has not three cells: %s', $heading, $line);

                    continue;
                }
                [$service, $methods, $checks] = $cells;
                if ($checks === '') {
                    $findings[] = sprintf('The row of %s in "%s" does not say what the service checks itself.', $service, $heading);
                }
                if (preg_match('/^`([A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+)`$/', $service, $name) !== 1) {
                    $findings[] = sprintf('A row in "%s" does not name one backticked class: %s', $heading, $line);

                    continue;
                }
                $class = 'Vereinshafen\\' . $name[1];
                if (!class_exists($class)) {
                    $findings[] = sprintf('The class %s described in "%s" does not exist in the application.', $name[1], $heading);

                    continue;
                }

                $named = [];
                preg_match_all('/`([^`]*)`/', $methods, $ticks);
                foreach ($ticks[1] as $tick) {
                    if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\(\)$/', $tick, $method) !== 1) {
                        $findings[] = sprintf('The row of %s in "%s" names "%s", which is no method written as name().', $name[1], $heading, $tick);

                        continue;
                    }
                    $named[] = $method[1];
                }

                $public = self::publicMethods($class);
                foreach ($named as $method) {
                    if (!in_array($method, $public, true)) {
                        $findings[] = sprintf('The row of %s in "%s" names the method %s(), which the class does not have as a public method.', $name[1], $heading, $method);
                    }
                }
                foreach ($public as $method) {
                    if (!in_array($method, $named, true)) {
                        $findings[] = sprintf('The class %s has the public method %s(), which the row in "%s" does not name.', $name[1], $method, $heading);
                    }
                }
            }
        }

        return $findings;
    }

    /** @return array<string, list<class-string>> the classes of each subsection by heading text */
    public static function classes(string $chapter): array
    {
        $classes = [];
        foreach (self::subsections($chapter) as $heading => $body) {
            $classes[$heading] = [];
            foreach (self::rows($body) as $cells) {
                if (preg_match('/^`([A-Za-z_][A-Za-z0-9_\\\\]*)`$/', $cells[0], $name) === 1 && class_exists('Vereinshafen\\' . $name[1])) {
                    $classes[$heading][] = 'Vereinshafen\\' . $name[1];
                }
            }
        }

        return $classes;
    }

    /** @return array<string, string> the body of each level-3 subsection by heading text, without fenced code */
    private static function subsections(string $chapter): array
    {
        $sections = [];
        $current = null;
        $fenced = false;
        foreach (explode("\n", $chapter) as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $fenced = !$fenced;

                continue;
            }
            if ($fenced) {
                continue;
            }
            if (preg_match('/^(#{2,3})[ \t]+(.*?)[ \t]*(\{[^}\n]*\})?[ \t]*$/u', $line, $match) === 1) {
                $current = $match[1] === '###' ? $match[2] : null;
                if ($current !== null) {
                    $sections[$current] = '';
                }

                continue;
            }
            if ($current !== null) {
                $sections[$current] .= $line . "\n";
            }
        }

        return $sections;
    }

    /**
     * The rows of the service tables (header `| Dienst | Methoden | Prüft selbst |`) in one subsection.
     *
     * @return list<list<string>> the cells of each row
     */
    private static function rows(string $body): array
    {
        $rows = [];
        $inTable = false;
        $isServiceTable = false;
        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '|')) {
                $inTable = false;

                continue;
            }
            $cells = array_map(
                static fn(string $cell): string => trim(str_replace('\\|', '|', $cell)),
                preg_split('/(?<!\\\\)\|/', trim(substr($line, 1, str_ends_with($line, '|') && strlen($line) > 1 ? -1 : null))) ?: [],
            );
            if (!$inTable) {
                $inTable = true;
                $isServiceTable = $cells === self::HEADER;

                continue;
            }
            if (!$isServiceTable || preg_match('/^\|[\s:|-]+\|?$/', $line) === 1) {
                continue;
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /** @return list<string> the public methods the class declares or inherits, without those starting with `__` */
    private static function publicMethods(string $class): array
    {
        if (!class_exists($class)) {
            return [];
        }
        $methods = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), '__')) {
                $methods[] = $method->getName();
            }
        }

        return $methods;
    }
}
