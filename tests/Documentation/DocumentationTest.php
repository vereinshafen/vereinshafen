<?php

namespace Vereinshafen\Tests\Documentation;

use Composer\Autoload\ClassLoader;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Finder\Finder;
use Vereinshafen\Tests\ModulesDirectory;

final class DocumentationTest extends KernelTestCase
{
    use ModulesDirectory;

    private const string PROJECT = __DIR__.'/../..';

    public function testDOC_01(): void
    {
        $application = new Application(self::bootKernel());
        $guide = self::guideText('docs/betrieb');

        $commands = array_keys($application->all('app'));
        self::assertNotEmpty($commands);
        foreach ($commands as $command) {
            self::assertTrue(self::names($guide, $command), "docs/betrieb/ does not name the command $command.");
        }
    }

    public function testDOC_02(): void
    {
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find('debug:container'));
        $tester->execute(['--env-vars' => true]);
        preg_match_all('/^ {2}(\S+) +\S/m', $tester->getDisplay(), $matches);
        $containerVariables = array_diff($matches[1], ['Name']);

        self::assertFileExists(self::PROJECT.'/.env.example');
        preg_match_all('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)=/m', (string) file_get_contents(self::PROJECT.'/.env.example'), $matches);
        $exampleVariables = $matches[1];

        $guide = self::guideText('docs/betrieb');
        self::assertNotEmpty($containerVariables);
        self::assertNotEmpty($exampleVariables);
        foreach (array_unique([...$containerVariables, ...$exampleVariables]) as $variable) {
            self::assertTrue(self::names($guide, $variable), "docs/betrieb/ does not name the setting $variable.");
        }
    }

    public function testDOC_03(): void
    {
        $files = [realpath(self::PROJECT.'/README.md')];
        if (is_dir(self::PROJECT.'/docs')) {
            foreach ((new Finder())->files()->in(self::PROJECT.'/docs')->name('*.md') as $file) {
                $files[] = $file->getRealPath();
            }
        }

        foreach ($files as $file) {
            preg_match_all('/!?\[[^\]]*\]\(<?([^)\s>]+)>?(?:\s+"[^"]*")?\)/', self::withoutCode((string) file_get_contents($file)), $matches);
            foreach ($matches[1] as $link) {
                if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)) {
                    continue;
                }
                $path = strtok($link, '#');
                $anchor = str_contains($link, '#') ? substr($link, strpos($link, '#') + 1) : null;
                $target = str_starts_with($link, '#') ? $file : \dirname($file).'/'.rawurldecode((string) $path);
                self::assertFileExists($target, "$file links to $link, which does not exist.");
                if (null !== $anchor) {
                    self::assertContains(rawurldecode($anchor), self::anchors($target), "$file links to $link, whose heading does not exist.");
                }
            }
        }
    }

    public function testDOC_06(): void
    {
        $guide = self::guideText('docs/entwickler');

        foreach (self::moduleApiTypes() as $type) {
            $shortName = substr($type, strrpos($type, '\\') + 1);
            self::assertTrue(self::names($guide, $shortName) || str_contains($guide, $type), "docs/entwickler/ does not name $type.");
        }
    }

    public function testDOC_07(): void
    {
        $guide = self::guideText('docs/entwickler');
        preg_match_all('/^#{1,6}\s+(.+)$/m', self::withoutCode($guide), $matches);
        $headings = mb_strtolower(implode("\n", $matches[1]));

        foreach (['bauen', 'testen', 'veröffentlichen', 'installieren'] as $step) {
            self::assertStringContainsString($step, $headings, "docs/entwickler/ has no section on \"$step\".");
        }

        $paragraphs = (array) preg_split('/\n\s*\n/', $guide);
        $unstable = array_filter($paragraphs, static fn (mixed $paragraph): bool => \is_string($paragraph) && str_contains($paragraph, '1.0') && 1 === preg_match('/änder/iu', $paragraph));
        self::assertNotEmpty($unstable, 'docs/entwickler/ does not say that the module interface may still change before 1.0.');
    }

    /**
     * The Markdown files of a guide folder, joined.
     */
    private static function guideText(string $folder): string
    {
        self::assertDirectoryExists(self::PROJECT.'/'.$folder);
        $text = '';
        foreach ((new Finder())->files()->in(self::PROJECT.'/'.$folder)->name('*.md') as $file) {
            $text .= $file->getContents()."\n\n";
        }
        self::assertNotSame('', $text, "$folder has no Markdown file.");

        return $text;
    }

    private static function names(string $text, string $name): bool
    {
        return 1 === preg_match('/(?<![\w:-])'.preg_quote($name, '/').'(?![\w:-])/u', $text);
    }

    private static function withoutCode(string $markdown): string
    {
        return (string) preg_replace('/^(```|~~~).*?^\1/ms', '', $markdown);
    }

    /**
     * The anchors GitHub gives the headings of a Markdown file.
     *
     * @return list<string>
     */
    private static function anchors(string $file): array
    {
        if (!str_ends_with($file, '.md')) {
            return [];
        }
        preg_match_all('/^#{1,6}\s+(.+?)\s*#*\s*$/m', self::withoutCode((string) file_get_contents($file)), $matches);

        $anchors = [];
        $seen = [];
        foreach ($matches[1] as $heading) {
            $slug = str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($heading)));
            $count = $seen[$slug] ?? 0;
            $seen[$slug] = $count + 1;
            $anchors[] = 0 === $count ? $slug : "$slug-$count";
        }

        return $anchors;
    }

    /**
     * The classes and interfaces under Vereinshafen\ModuleApi, by Composer's
     * class map and its PSR-4 folders.
     *
     * @return list<string>
     */
    private static function moduleApiTypes(): array
    {
        $namespace = 'Vereinshafen\\ModuleApi\\';
        $types = [];
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $types = [...$types, ...array_keys($loader->getClassMap())];
            foreach ($loader->getPrefixesPsr4()['Vereinshafen\\'] ?? [] as $directory) {
                if (!is_dir($directory.'/ModuleApi')) {
                    continue;
                }
                foreach ((new Finder())->files()->in($directory.'/ModuleApi')->name('*.php') as $file) {
                    $types[] = $namespace.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
                }
            }
        }

        return array_values(array_filter(
            array_unique($types),
            static fn (string $type): bool => str_starts_with($type, $namespace) && (class_exists($type) || interface_exists($type)),
        ));
    }
}
