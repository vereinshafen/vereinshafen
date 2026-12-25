<?php

namespace Vereinshafen\Core\Tests\Linter;

use Closure;
use LogicException;
use ReflectionClass;
use ReflectionFunction;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Node\AutoEscapeNode;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Filter\RawFilter;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Source;

/**
 * Finds the places where a template writes unescaped HTML (SEC-16): a `|raw`, a function or filter of the project
 * declared safe for HTML, a block with another escaping than html. Every such place is either in a list here, with
 * its reason, or reported. Not seen: HTML built in PHP, Symfony's own safe functions, templates of modules from outside.
 */
final class TemplateOutput
{
    /**
     * Template (logical name) => printed expression whose output is unescaped => reason.
     */
    public const array ALLOWED = [
        'dashboard/dashboard.html.twig' => [
            'rendered.html' => 'The HTML of a widget, rendered by its own template, which escapes its values.',
        ],
        'mail/frame.html.twig' => [
            'head' => 'The head of the mail, rendered by the mail template, which escapes its values.',
            'content' => 'The body of the mail, rendered by the mail template or cleaned by mail_html.',
            'foot' => 'The foot of the mail, rendered by the mail template, which escapes its values.',
        ],
        'settings/index.html.twig' => [
            'card.html' => 'The HTML of a settings card, rendered by its own template, which escapes its values.',
        ],
        'security/login.html.twig' => [
            'below' => 'The HTML that login providers put below the form, rendered by their own templates.',
        ],
        'second_factor/setup.html.twig' => [
            'qr' => 'The QR code, an SVG made by the QR library from the secret URI.',
        ],
    ];

    /**
     * Name of a function or filter of the project declared safe for HTML => reason.
     */
    public const array SAFE_CALLABLES = [
        'icon' => 'Returns the SVG of an icon of the icon folder, chosen by name; the class is escaped.',
        'slot' => 'Returns the HTML that the modules render into a slot, each from its own template.',
        'mail_html' => 'Cleans the HTML of a mail through the sanitizer before it is output.',
    ];

    public function __construct(private readonly Environment $twig)
    {
    }

    /**
     * @return iterable<Source>
     */
    public function sources(): iterable
    {
        $loader = $this->twig->getLoader();
        if (!$loader instanceof FilesystemLoader) {
            throw new LogicException('The Twig loader is not a FilesystemLoader.');
        }
        // The main namespace first: the folder of the core is also known as @Core, and each file counts once.
        $namespaces = $loader->getNamespaces();
        usort($namespaces, static fn(string $a, string $b): int => ($b === FilesystemLoader::MAIN_NAMESPACE) <=> ($a === FilesystemLoader::MAIN_NAMESPACE));
        $seen = [];
        foreach ($namespaces as $namespace) {
            foreach ($loader->getPaths($namespace) as $path) {
                if (str_contains($path, '/vendor/') || !is_dir($path)) {
                    continue;
                }
                foreach ((new Finder())->files()->in($path)->name('*.twig')->sortByName() as $file) {
                    if (isset($seen[$file->getRealPath()])) {
                        continue;
                    }
                    $seen[$file->getRealPath()] = true;
                    $name = ($namespace === FilesystemLoader::MAIN_NAMESPACE ? '' : '@' . $namespace . '/') . $file->getRelativePathname();
                    yield new Source((string) file_get_contents($file->getPathname()), $name, $file->getPathname());
                }
            }
        }
    }

    /**
     * @param iterable<Source> $sources
     *
     * @return list<string>
     */
    public function findings(iterable $sources): array
    {
        $findings = [];
        foreach ($sources as $source) {
            $module = $this->twig->parse($this->twig->tokenize($source));
            $this->walk($module, $source, $findings);
        }

        return array_values(array_unique($findings));
    }

    /**
     * @param list<string> $findings
     */
    private function walk(Node $node, Source $source, array &$findings): void
    {
        $name = $source->getName();
        $found = null;
        if ($node instanceof RawFilter) {
            $expression = self::print($node->getNode('node'));
            if (!isset(self::ALLOWED[$name][$expression])) {
                $found = 'raw ' . $expression;
            }
        } elseif ($node instanceof FunctionExpression || $node instanceof FilterExpression) {
            $callable = $node->getAttribute('twig_callable');
            $called = $callable->getName();
            if (array_intersect(['html', 'all'], $callable->getSafe(new Node()) ?? []) !== [] && self::isOfProject($callable->getCallable()) && !isset(self::SAFE_CALLABLES[$called])) {
                $found = 'safe callable ' . $called;
            }
        } elseif ($node instanceof AutoEscapeNode && $node->getAttribute('value') !== 'html') {
            $found = 'autoescape ' . var_export($node->getAttribute('value'), true);
        }
        if ($found !== null) {
            $findings[] = $name . ':' . $node->getTemplateLine() . ': ' . $found;
        }

        foreach ($node as $child) {
            $this->walk($child, $source, $findings);
        }
        if ($node instanceof ModuleNode && $node->hasAttribute('embedded_templates')) {
            foreach ($node->getAttribute('embedded_templates') as $embedded) {
                $this->walk($embedded, $source, $findings);
            }
        }
    }

    private static function isOfProject(mixed $callable): bool
    {
        $class = match (true) {
            $callable instanceof Closure => (new ReflectionFunction($callable))->getClosureScopeClass()?->getName(),
            is_array($callable) => is_object($callable[0]) ? $callable[0]::class : (string) $callable[0],
            is_string($callable) && str_contains($callable, '::') => explode('::', $callable)[0],
            default => null,
        };

        return $class !== null && str_starts_with($class, 'Vereinshafen\\');
    }

    private static function attribute(Node $node): string
    {
        return $node instanceof ConstantExpression ? (string) $node->getAttribute('value') : self::print($node);
    }

    private static function print(Node $node): string
    {
        return match (true) {
            $node instanceof NameExpression => $node->getAttribute('name'),
            $node instanceof ConstantExpression => var_export($node->getAttribute('value'), true),
            $node instanceof GetAttrExpression => self::print($node->getNode('node')) . '.' . self::attribute($node->getNode('attribute')),
            $node instanceof FunctionExpression => $node->getAttribute('name') . '(' . self::print($node->getNode('arguments')) . ')',
            default => implode(', ', array_map(self::print(...), iterator_to_array($node))) ?: (new ReflectionClass($node))->getShortName(),
        };
    }
}
