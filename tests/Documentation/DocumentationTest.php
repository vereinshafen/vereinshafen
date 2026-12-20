<?php

namespace Vereinshafen\Core\Tests\Documentation;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Environment\EnvironmentCheck;
use Vereinshafen\Core\Module\ExtensionPoints;

final class DocumentationTest extends KernelTestCase
{
    #[Test]
    public function DOC_01_CommandsAreDescribed(): void
    {
        $application = new Application(self::bootKernel());
        $commands = array_filter(
            array_keys($application->all()),
            static fn(string $name): bool => str_starts_with($name, 'vereinshafen:')
        );
        self::assertNotEmpty($commands, 'The program offers no vereinshafen:* command.');

        $guide = self::readGuide('operation');
        foreach ($commands as $command) {
            self::assertStringContainsString($command, $guide, sprintf('The command %s is not described in docs/operation/.', $command));
        }
    }

    #[Test]
    public function DOC_02_SettingsAreDescribed(): void
    {
        $variables = EnvironmentCheck::variables();
        self::assertNotEmpty($variables, 'The environment check knows no variable.');

        $guide = self::readGuide('operation');
        foreach ($variables as $variable) {
            self::assertMatchesRegularExpression(
                '/(?<![A-Z0-9_])' . preg_quote($variable, '/') . '(?![A-Z0-9_])/',
                $guide,
                sprintf('The variable %s is not described in docs/operation/.', $variable)
            );
        }
    }

    #[Test]
    public function DOC_03_ExtensionPointsAreDescribed(): void
    {
        $points = ExtensionPoints::all();
        self::assertNotEmpty($points, 'The module interface has no extension point.');

        $handbook = self::readGuide('dev');
        foreach ($points as $name => $heading) {
            self::assertMatchesRegularExpression(
                '/^#{1,6}[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*$/m',
                $handbook,
                sprintf('The extension point %s has no heading "%s" in docs/dev/.', $name, $heading)
            );
        }
    }

    #[Test]
    public function DOC_06_ModuleRepositoryIsDescribed(): void
    {
        $file = dirname(__DIR__, 2) . '/docs/dev/module-repository.md';
        self::assertFileExists($file);
        $page = (string) file_get_contents($file);

        foreach (['Tests gegen die Anwendung', 'Release', 'Installieren', 'Passende Versionen angeben'] as $heading) {
            self::assertMatchesRegularExpression('/^## ' . $heading . '[ \t]*$/m', $page, sprintf('The page has no heading "%s".', $heading));
        }
        foreach (['requires-core', 'modules/', 'webcodingcat/vereinshafen-example-module'] as $name) {
            self::assertStringContainsString($name, $page);
        }
    }

    /** All Markdown files of one guide below docs/, concatenated. */
    private static function readGuide(string $guide): string
    {
        $directory = dirname(__DIR__, 2) . '/docs/' . $guide;
        self::assertDirectoryExists($directory);

        $text = '';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'md') {
                $text .= file_get_contents($file->getPathname()) . "\n";
            }
        }

        return $text;
    }
}
