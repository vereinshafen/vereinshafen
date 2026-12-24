<?php

namespace Vereinshafen\Core\Tests\Documentation;

use DOMElement;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Backup\BackupWriter;
use Vereinshafen\Core\Environment\EnvironmentCheck;
use Vereinshafen\Core\Install\Emergency;
use Vereinshafen\Core\Install\UpdateRun;
use Vereinshafen\Core\Install\WebInstaller;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ExtensionPoints;
use Vereinshafen\Core\Module\ModuleInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpload;
use Vereinshafen\Core\Tests\Support\AdminFixture;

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
        foreach (['requires-core', 'modules/', 'vereinshafen/module-example'] as $name) {
            self::assertStringContainsString($name, $page);
        }
    }

    #[Test]
    public function DOC_06_TakeOverIsDescribed(): void
    {
        // The method by which the manifest of a module reports its version.
        $method = (new ReflectionMethod(ModuleInterface::class, 'version'))->getName() . '()';
        $heading = 'Eine neue Version übernehmen';

        $pattern = '/^##[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^##[ \t]|\z)/msu';

        self::assertSame(1, preg_match($pattern, self::readGuide('dev'), $section), sprintf('The developer handbook has no section "%s".', $heading));
        self::assertStringContainsString($method, $section[2] ?? '', sprintf('The section "%s" does not name %s.', $heading, $method));
    }

    #[Test]
    public function DOC_06_UploadAndUninstallAreDescribed(): void
    {
        $heading = 'Hochladen und deinstallieren';
        $pattern = '/^##[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^##[ \t]|\z)/msu';

        self::assertSame(1, preg_match($pattern, self::readGuide('dev'), $section), sprintf('The developer handbook has no section "%s".', $heading));
        foreach (['Release', 'ZIP', 'requires-core'] as $name) {
            self::assertStringContainsString($name, $section[2] ?? '', sprintf('The section "%s" does not name %s.', $heading, $name));
        }
    }

    /**
     * Each way of operating without a command line: the class that implements it and its section in the operation guide.
     *
     * @return iterable<string, array{class-string, string}>
     */
    public static function noCommandLineWays(): iterable
    {
        yield 'installation' => [WebInstaller::class, 'Installation im Browser'];
        yield 'update' => [UpdateRun::class, 'Update im Browser'];
        yield 'background work' => [CronToken::class, 'Hintergrundarbeit über eine Webadresse'];
        yield 'backup and restore' => [BackupWriter::class, 'Sicherung und Wiederherstellung im Browser'];
        yield 'emergencies' => [Emergency::class, 'Notfälle per Datei'];
        yield 'module upload' => [ModuleUpload::class, 'Ein Modul hochladen'];
    }

    /** @param class-string $implementation */
    #[Test]
    #[DataProvider('noCommandLineWays')]
    public function DOC_07_NoCommandLineWaysAreDescribed(string $implementation, string $heading): void
    {
        self::assertTrue(class_exists($implementation), sprintf('The way "%s" is not built: %s is missing.', $heading, $implementation));

        self::assertMatchesRegularExpression(
            '/^#{2,6}[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*$/m',
            self::readGuide('operation'),
            sprintf('The operation guide has no section "%s".', $heading)
        );
    }

    #[Test]
    public function DOC_08_RolesAreDescribed(): void
    {
        // Not the kernel of the tests, which has no core modules of its own.
        $kernel = new Kernel('test', false);
        $kernel->boot();
        $rights = [];
        foreach ($kernel->moduleSource()->packages(new ModuleState()) as $package) {
            if ($package->delivered) {
                $manifest = new ($package->manifest)();
                self::assertInstanceOf(ModuleInterface::class, $manifest);
                $rights = [...$rights, ...$manifest->rights()];
            }
        }
        self::assertNotEmpty($rights, 'The core modules bring no right.');

        $guide = self::readGuide('user');
        self::assertMatchesRegularExpression('/^## Rollen[ \t]*$/m', $guide);
        $guide = (string) preg_replace('/\s+/', ' ', $guide);
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $translator = $container->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        foreach ($rights as $right) {
            $label = $translator->trans($right->labelKey, [], $right->domain(), 'de');
            self::assertNotSame($right->labelKey, $label, 'The right has no German label.');
            self::assertStringContainsString($label, $guide, sprintf('The right %s ("%s") is not described in docs/user/.', $right->key, $label));
        }
        $kernel->shutdown();
    }

    #[Test]
    public function DOC_08_CoreRightsAreDescribed(): void
    {
        self::bootKernel();
        $client = self::getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/roles/new');
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $labels = [];
        foreach ($page->filter('input[type="checkbox"][name="rights[]"]') as $box) {
            self::assertInstanceOf(DOMElement::class, $box);
            if (str_starts_with($box->getAttribute('value'), 'core.')) {
                $label = $page->filter(sprintf('label[for="%s"]', $box->getAttribute('id')));
                self::assertCount(1, $label, sprintf('The right %s has no label.', $box->getAttribute('value')));
                $labels[$box->getAttribute('value')] = trim($label->text());
            }
        }
        self::assertNotEmpty($labels, 'The role form offers no right of the core.');

        $guide = (string) preg_replace('/\s+/', ' ', self::readGuide('user'));
        foreach ($labels as $key => $label) {
            self::assertStringContainsString($label, $guide, sprintf('The right %s ("%s") is not described in docs/user/.', $key, $label));
        }
    }

    #[Test]
    public function DOC_08_OwnDataIsDescribed(): void
    {
        // The labels as the interface shows them: texts of the delivered modules' German translations.
        $kernel = new Kernel('test', false);
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $translator = $container->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');
        $texts = [];
        foreach ($catalogue->getDomains() as $domain) {
            $texts = [...$texts, ...array_values($catalogue->all($domain))];
        }
        $kernel->shutdown();

        $guide = self::readGuide('user');
        self::assertSame(1, preg_match('/^## Meine Daten[ \t]*$(.*?)(?=^## |\z)/ms', $guide, $section), 'The user guide has no section "Meine Daten".');
        $section = (string) preg_replace('/\s+/', ' ', $section[1] ?? '');
        foreach (['Eigene Daten bearbeiten', 'Mitglied darf ändern'] as $label) {
            self::assertContains($label, $texts, sprintf('The interface has no label "%s".', $label));
            self::assertStringContainsString($label, $section, sprintf('The section "Meine Daten" does not name "%s".', $label));
        }
    }

    #[Test]
    public function MOD_30_HandbookNamesKeysForRefusedInput(): void
    {
        $heading = 'Befehle, Übersetzungen, Texte';
        $pattern = '/^##[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^##[ \t]|\z)/msu';
        $guide = self::readGuide('dev');

        self::assertSame(1, preg_match($pattern, $guide, $section), sprintf('The developer handbook has no section "%s".', $heading));
        $section = $section[2] ?? '';
        // The ways a module passes a refused-input message: constraint message, invalid_message, buildViolation().
        foreach (['invalid_message', 'buildViolation', 'setTranslationDomain', 'translation_domain'] as $name) {
            self::assertStringContainsString($name, $section, sprintf('The section "%s" does not name %s.', $heading, $name));
        }
        self::assertMatchesRegularExpression("/message:\\s*'[a-z0-9_]+(\\.[a-z0-9_]+)+'/", $section, sprintf('The section "%s" has no example of a constraint message given as a key.', $heading));

        // No paragraph about the messages of refused input still asks for a text translated beforehand.
        foreach (preg_split('/\n\s*\n/', $guide) ?: [] as $paragraph) {
            if (preg_match('/Constraint|invalid_message|buildViolation|Meldung/u', $paragraph) === 1) {
                self::assertDoesNotMatchRegularExpression('/(schon|bereits|fertig)\s+übersetzt/iu', $paragraph, sprintf('docs/dev/ still recommends finished texts: %s', $paragraph));
            }
        }
        self::assertDoesNotMatchRegularExpression('/(message:|\'invalid_message\'\s*=>)\s*\$[^,\n]*->trans\(/', $guide, 'An example in docs/dev/ still passes a finished text as a message.');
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
