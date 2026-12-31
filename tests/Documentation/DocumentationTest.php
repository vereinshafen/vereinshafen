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

    private const string PROJECT = __DIR__ . '/../..';

    public function testDOC_01_EveryCommandInOperationGuide(): void
    {
        $application = new Application(self::bootKernel());
        $guide = self::guideText('docs/betrieb');

        $commands = array_keys($application->all('app'));
        self::assertNotEmpty($commands);
        foreach ($commands as $command) {
            self::assertTrue(self::names($guide, $command), "docs/betrieb/ does not name the command $command.");
        }
    }

    public function testDOC_02_EverySettingInOperationGuide(): void
    {
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find('debug:container'));
        $tester->execute(['--env-vars' => true]);
        preg_match_all('/^ {2}(\S+) +\S/m', $tester->getDisplay(), $matches);
        $containerVariables = array_diff($matches[1], ['Name']);

        self::assertFileExists(self::PROJECT . '/.env.example');
        $envExample = (string) file_get_contents(self::PROJECT . '/.env.example');
        preg_match_all('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)=/m', $envExample, $matches);
        $exampleVariables = $matches[1];

        $guide = self::guideText('docs/betrieb');
        self::assertNotEmpty($containerVariables);
        self::assertNotEmpty($exampleVariables);
        foreach (array_unique([...$containerVariables, ...$exampleVariables]) as $variable) {
            self::assertTrue(self::names($guide, $variable), "docs/betrieb/ does not name the setting $variable.");
        }
    }

    public function testDOC_03_LinkedFilesExist(): void
    {
        $files = [realpath(self::PROJECT . '/README.md')];
        if (is_dir(self::PROJECT . '/docs')) {
            foreach ((new Finder())->files()->in(self::PROJECT . '/docs')->name('*.md') as $file) {
                $files[] = $file->getRealPath();
            }
        }

        foreach ($files as $file) {
            $text = self::withoutCode((string) file_get_contents($file));
            preg_match_all('/!?\[[^\]]*\]\(<?([^)\s>]+)>?(?:\s+"[^"]*")?\)/', $text, $matches);
            foreach ($matches[1] as $link) {
                if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)) {
                    continue;
                }
                $path = strtok($link, '#');
                $target = str_starts_with($link, '#') ? $file : dirname($file) . '/' . rawurldecode((string) $path);
                self::assertFileExists($target, "$file links to $link, which does not exist.");
            }
        }
    }

    public function testDOC_06_EveryExtensionPointInHandbook(): void
    {
        $guide = self::guideText('docs/entwickler');

        foreach (self::moduleApiTypes() as $type) {
            $shortName = substr($type, strrpos($type, '\\') + 1);
            $isNamed = self::names($guide, $shortName) || str_contains($guide, $type);
            self::assertTrue($isNamed, "docs/entwickler/ does not name $type.");
        }
    }

    /**
     * The Markdown files of a guide folder, joined.
     */
    private static function guideText(string $folder): string
    {
        self::assertDirectoryExists(self::PROJECT . '/' . $folder);
        $text = '';
        foreach ((new Finder())->files()->in(self::PROJECT . '/' . $folder)->name('*.md') as $file) {
            $text .= $file->getContents() . "\n\n";
        }
        self::assertNotSame('', $text, "$folder has no Markdown file.");

        return $text;
    }

    private static function names(string $text, string $name): bool
    {
        return preg_match('/(?<![\w:-])' . preg_quote($name, '/') . '(?![\w:-])/u', $text) === 1;
    }

    private static function withoutCode(string $markdown): string
    {
        return (string) preg_replace('/^(```|~~~).*?^\1/ms', '', $markdown);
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
                if (!is_dir($directory . '/ModuleApi')) {
                    continue;
                }
                foreach ((new Finder())->files()->in($directory . '/ModuleApi')->name('*.php') as $file) {
                    $types[] = $namespace . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
                }
            }
        }

        return array_values(array_filter(
            array_unique($types),
            static fn (string $type): bool => str_starts_with($type, $namespace)
                && (class_exists($type) || interface_exists($type))
        ));
    }
}
