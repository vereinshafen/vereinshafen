<?php

namespace Vereinshafen\Core\Tests\Documentation;

use Closure;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use DOMElement;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Access\RightProviderInterface;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Backup\BackupWriter;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Install\Emergency;
use Vereinshafen\Core\Install\UpdateRun;
use Vereinshafen\Core\Install\WebInstaller;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpload;
use Vereinshafen\Core\Security\AccountProviderInterface;
use Vereinshafen\Core\Security\AdminPassword;
use Vereinshafen\Core\Setup\AdminSetup;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ExtensionPointCensus;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\ModulePlaces;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\ServiceChapter;
use Vereinshafen\Core\Tests\Support\SettingsCensus;
use Vereinshafen\Core\Tests\Support\TestKernel;
use Vereinshafen\Login\MemberPasswords;
use Vereinshafen\Members\Rank\RankService;

final class DocumentationTest extends KernelTestCase
{
    /** What docs/dev/ says for each place the census asks per module. */
    private const array PLACE_TERMS = [
        'publicRoutes' => 'public: true',
        'sources' => 'extra.vereinshafen.sources',
        'styles' => 'assets/styles.css',
        'controllers' => 'assets/controllers/',
    ];

    /** What docs/dev/ says for the files a module stores; their owner is the module. */
    private const string STORED_FILES_TERM = 'File\\FileStorage';

    /** The subjects DOC-10 lists, as the headings of the subsections of the chapter "Dienste zum Schreiben". */
    private const array SERVICE_SUBJECTS = [
        'Bereiche',
        'Rollen und ihre Vergabe',
        'Mitglieder mit Status, Rang und eigenen Feldern',
        'Bank- und Kassenkonten',
        'Kategorien',
        'Buchungen mit Aufteilungen, Umbuchungen und Belegen',
        'Jahresabschluss',
        'Massenmails',
        'Kontoauszug aus einer Datei lesen',
        'Mail-Einstellungen',
        'Hintergrundarbeit einmal laufen lassen',
    ];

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
        $variables = SettingsCensus::variables(dirname(__DIR__, 2));
        self::assertNotEmpty($variables, 'The census finds no setting.');
        foreach (Setting::cases() as $setting) {
            self::assertContains($setting->value, $variables, sprintf('The setting %s read outside the container is not in the census.', $setting->value));
        }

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
    public function DOC_02_CensusFindsAModuleVariable(): void
    {
        self::withModule('census', static function (Kernel $kernel): void {
            self::assertContains('VEREINSHAFEN_CENSUS_GREETING', SettingsCensus::variables($kernel->getProjectDir()));
        });
    }

    #[Test]
    public function DOC_03_TaggedInterfacesAreDescribed(): void
    {
        // Not the kernel of the tests, which has no core modules of its own.
        $interfaces = (new ExtensionPointCensus(new Kernel('test', false)))->taggedInterfaces();
        self::assertNotEmpty($interfaces, 'The application tags the services of no interface.');

        $handbook = self::readGuide('dev');
        foreach ($interfaces as $interface => $tags) {
            $name = substr($interface, (int) strrpos($interface, '\\') + 1);
            self::assertMatchesRegularExpression(
                '/(?<![A-Za-z0-9_])' . preg_quote($name, '/') . '(?![A-Za-z0-9_])/',
                $handbook,
                sprintf('The interface %s (tag %s) is not named in docs/dev/.', $interface, implode(', ', $tags))
            );
        }
    }

    #[Test]
    public function DOC_03_ModulePlacesAreDescribed(): void
    {
        $terms = self::PLACE_TERMS;
        $places = array_map(
            static fn(ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod(ModulePlaces::class, '__construct'))->getParameters()
        );
        self::assertNotEmpty($places, 'The census asks no place per module.');

        $handbook = self::readGuide('dev');
        foreach ($places as $place) {
            self::assertArrayHasKey($place, $terms, sprintf('The census asks the place %s per module, which this test does not look for in docs/dev/.', $place));
            self::assertStringContainsString($terms[$place], $handbook, sprintf('The place %s ("%s") is not named in docs/dev/.', $place, $terms[$place]));
        }
        // Stored files exist only after a module stored one; their owner is the module.
        self::assertStringContainsString(self::STORED_FILES_TERM, $handbook, 'The stored files by their owner are not named in docs/dev/.');

        self::assertNotEmpty(ExtensionPointCensus::MANIFEST_METHODS);
        foreach (ExtensionPointCensus::MANIFEST_METHODS as $method) {
            self::assertTrue(method_exists(ModuleInterface::class, $method), sprintf('The manifest has no method %s().', $method));
            self::assertStringContainsString($method . '()', $handbook, sprintf('The manifest method %s() is not named in docs/dev/.', $method));
        }
    }

    /** @return iterable<string, array{Closure(ExtensionPointCensus): void}> */
    public static function whatTheCensusModuleBrings(): iterable
    {
        yield 'an interface with an autoconfigured tag' => [static function (ExtensionPointCensus $census): void {
            $interfaces = $census->taggedInterfaces();
            self::assertArrayHasKey('Vereinshafen\\Fixture\\Census\\CensusPointInterface', $interfaces);
            self::assertSame(['census.point'], $interfaces['Vereinshafen\\Fixture\\Census\\CensusPointInterface']);
        }];
        yield 'a public page' => [static function (ExtensionPointCensus $census): void {
            self::assertSame(['census_hello'], $census->modulePlaces('census')->publicRoutes);
        }];
        yield 'a source on another server' => [static function (ExtensionPointCensus $census): void {
            self::assertSame(['script' => ['https://scripts.example.net']], $census->modulePlaces('census')->sources);
        }];
        yield 'a style sheet' => [static function (ExtensionPointCensus $census): void {
            $styles = $census->modulePlaces('census')->styles;
            self::assertCount(1, $styles);
            self::assertStringStartsWith('/assets/census/styles', $styles[0]);
        }];
        yield 'a script controller' => [static function (ExtensionPointCensus $census): void {
            self::assertSame(['census--hello'], $census->modulePlaces('census')->controllers);
        }];
    }

    /** @param Closure(ExtensionPointCensus): void $check */
    #[Test]
    #[DataProvider('whatTheCensusModuleBrings')]
    public function DOC_03_CensusFindsWhatAModuleBrings(Closure $check): void
    {
        self::withModule('census', static function (Kernel $kernel) use ($check): void {
            $check(new ExtensionPointCensus($kernel));
        });
    }

    #[Test]
    public function DOC_03_RightProvidersAreNoExtensionPoint(): void
    {
        $interfaces = (new ExtensionPointCensus(new Kernel('test', false)))->taggedInterfaces();
        self::assertNotEmpty($interfaces, 'The application tags the services of no interface.');
        self::assertArrayNotHasKey(RightProviderInterface::class, $interfaces);

        self::withModule('census', static function (Kernel $kernel): void {
            $kernel->boot();
            $container = $kernel->getContainer()->get('test.service_container');
            self::assertInstanceOf(ContainerInterface::class, $container);
            $rights = $container->get(RightRegistry::class);
            self::assertInstanceOf(RightRegistry::class, $rights);
            self::assertTrue($rights->has(CoreRights::ROLES_GRANT), 'The rights of the core are not registered.');
            self::assertTrue($rights->has('census.see'), 'The rights of a module are not registered.');
        });
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function DOC_03_AccountProvidersAreNoExtensionPoint(): void
    {
        $interfaces = (new ExtensionPointCensus(new Kernel('test', false)))->taggedInterfaces();
        self::assertNotEmpty($interfaces, 'The application tags the services of no interface.');
        self::assertArrayNotHasKey(AccountProviderInterface::class, $interfaces);

        // The members and login modules run, with a member who holds the login role and a password.
        $login = new class('login') extends LoginTestCase {
            public function open(): void
            {
                $this->setUp();
            }

            public function close(): void
            {
                $this->tearDown();
            }

            /**
             * Logs a member in through the login form.
             *
             * @return array{string, string|null} the member's key, and the account the session belongs to (null: not logged in)
             */
            public function memberLogin(): array
            {
                $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
                $this->logIn('svea@example.org');
                $loggedIn = LoginForm::isLoggedIn($this->client);
                $tokens = $this->client->getContainer()->get('security.token_storage');
                self::assertInstanceOf(TokenStorageInterface::class, $tokens);

                return [self::key($member), $loggedIn ? $tokens->getToken()?->getUserIdentifier() : null];
            }
        };
        $login->open();
        try {
            [$member, $session] = $login->memberLogin();
            self::assertSame($member, $session, 'The member does not log in through the provider of the module login.');
        } finally {
            $login->close();
        }
    }

    #[Test]
    public function DOC_09_SecurityOfExtensionPointsDescribed(): void
    {
        // The terms the DOC-03 census looks for: tagged interfaces, places per module, stored files, manifest methods.
        $terms = [];
        foreach (array_keys((new ExtensionPointCensus(new Kernel('test', false)))->taggedInterfaces()) as $interface) {
            $terms[] = substr($interface, (int) strrpos($interface, '\\') + 1);
        }
        self::assertNotEmpty($terms, 'The application tags the services of no interface.');
        foreach ((new ReflectionMethod(ModulePlaces::class, '__construct'))->getParameters() as $parameter) {
            self::assertArrayHasKey($parameter->getName(), self::PLACE_TERMS, sprintf('The census asks the place %s per module, which this test does not look for.', $parameter->getName()));
            $terms[] = self::PLACE_TERMS[$parameter->getName()];
        }
        $terms[] = self::STORED_FILES_TERM;
        foreach (ExtensionPointCensus::MANIFEST_METHODS as $method) {
            $terms[] = $method . '()';
        }

        $handbook = self::readGuide('dev');
        $heading = "\n## Was der Kern absichert\n";
        $start = strpos("\n" . $handbook, $heading);
        self::assertNotFalse($start, 'docs/dev/ has no section "Was der Kern absichert".');
        $section = substr($handbook, $start + strlen($heading) - 1);
        if (preg_match('/^#{1,2} /m', $section, $next, PREG_OFFSET_CAPTURE) === 1) {
            $section = substr($section, 0, $next[0][1]);
        }

        /** @var list<list<string>> $rows the cells of each table row below the header */
        $rows = [];
        foreach (explode("\n", $section) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '|') || preg_match('/^\|[\s:|-]+\|$/', $line) === 1) {
                continue;
            }
            $rows[] = array_map(trim(...), explode('|', trim($line, '|')));
        }
        self::assertNotEmpty($rows, 'The section "Was der Kern absichert" has no table.');
        self::assertSame(['Erweiterungspunkt', 'Sichert der Kern', 'Bleibt beim Modul'], array_shift($rows), 'The table of "Was der Kern absichert" has other columns.');

        foreach ($terms as $term) {
            $pattern = '/(?<![A-Za-z0-9_])' . preg_quote($term, '/') . '(?![A-Za-z0-9_])/';
            $matching = array_values(array_filter($rows, static fn(array $cells): bool => preg_match($pattern, $cells[0]) === 1));
            self::assertNotEmpty($matching, sprintf('"%s" has no row in "Was der Kern absichert".', $term));
            foreach ($matching as $cells) {
                self::assertCount(3, $cells, sprintf('The row of "%s" has not three cells.', $term));
                self::assertNotSame('', $cells[1], sprintf('The row of "%s" does not say what the core secures.', $term));
                self::assertNotSame('', $cells[2], sprintf('The row of "%s" does not say what stays with the module.', $term));
            }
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

    #[Test]
    public function DOC_10_ServicesAreDescribed(): void
    {
        $chapter = ServiceChapter::cut(self::readGuide('dev'));

        self::assertNotSame('', $chapter, sprintf('docs/dev/ has no chapter "%s".', ServiceChapter::HEADING));
        $findings = ServiceChapter::findings($chapter, self::SERVICE_SUBJECTS);
        self::assertSame([], $findings, implode("\n", $findings));
    }

    #[Test]
    public function DOC_10_UnknownClassIsReported(): void
    {
        $chapter = self::plantedChapter('| `Core\Area\NoSuchService` | `create()` | Fragt das Recht. |');

        self::assertFinding(['Core\Area\NoSuchService'], ServiceChapter::findings($chapter, ['Bereiche']));
    }

    #[Test]
    public function DOC_10_UnknownMethodIsReported(): void
    {
        $chapter = self::plantedChapter(self::plantedRow(AreaService::class, null, 'vanish'));

        self::assertFinding(['Core\Area\AreaService', 'vanish()'], ServiceChapter::findings($chapter, ['Bereiche']));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function unnamedMethods(): iterable
    {
        yield 'AreaService without archive()' => [AreaService::class, 'archive'];
        yield 'RankService without the static constraints()' => [RankService::class, 'constraints'];
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('unnamedMethods')]
    public function DOC_10_UnnamedMethodIsReported(string $class, string $left): void
    {
        self::assertTrue((new ReflectionMethod($class, $left))->isPublic(), sprintf('%s has no public method %s().', $class, $left));
        $chapter = self::plantedChapter(self::plantedRow($class, $left, null));

        self::assertFinding([substr($class, strlen('Vereinshafen\\')), $left . '()'], ServiceChapter::findings($chapter, ['Bereiche']));
    }

    /** @return iterable<string, array{string}> */
    public static function missingSubjects(): iterable
    {
        yield 'a missing subsection' => ["## Dienste zum Schreiben\n\n### Kategorien\n\nText.\n"];
        yield 'a subsection without a service row' => ["## Dienste zum Schreiben\n\n### Bereiche\n\nNur Text, keine Tabelle.\n"];
    }

    #[Test]
    #[DataProvider('missingSubjects')]
    public function DOC_10_MissingSubjectIsReported(string $chapter): void
    {
        self::assertFinding(['"Bereiche"'], ServiceChapter::findings($chapter, ['Bereiche']));
    }

    #[Test]
    public function DOC_11_PasswordServicesCarryWarning(): void
    {
        $heading = 'Einrichtung und Passwörter';
        $chapter = ServiceChapter::cut(self::readGuide('dev'));
        $pattern = '/^###[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^#{2,3}[ \t]|\z)/msu';
        self::assertSame(1, preg_match($pattern, $chapter, $section), sprintf('The chapter "%s" has no subsection "%s".', ServiceChapter::HEADING, $heading));

        $described = ServiceChapter::classes($chapter)[$heading] ?? [];
        $findings = ServiceChapter::findings($chapter, [$heading]);
        foreach ([AdminSetup::class => 'run', AdminPassword::class => 'reset', MemberPasswords::class => 'set'] as $class => $method) {
            self::assertTrue((new ReflectionMethod($class, $method))->isPublic(), sprintf('%s has no public method %s().', $class, $method));
            self::assertContains($class, $described, sprintf('The subsection "%s" does not describe %s.', $heading, $class));
            $name = substr($class, strlen('Vereinshafen\\'));
            $own = array_filter($findings, static fn(string $finding): bool => str_contains($finding, $name));
            self::assertSame([], array_values($own), implode("\n", $own));
        }

        preg_match_all('/^:::[ \t]*warning\b[^\n]*\n(.*?)^:::[ \t]*$/msu', $section[2] ?? '', $containers);
        self::assertNotEmpty($containers[1], sprintf('The subsection "%s" has no warning container.', $heading));
        $warned = array_filter($containers[1], static function (string $text): bool {
            $text = (string) preg_replace('/\s+/u', ' ', $text);

            return str_contains($text, 'nur aus einem Serverbefehl') && str_contains($text, 'nie hinter einem Formular') && str_contains($text, 'Adresse des Moduls');
        });
        self::assertNotEmpty($warned, sprintf('No warning container of "%s" says to use the services from a server command only, never behind a form or an address of the module.', $heading));
    }

    #[Test]
    public function DOC_11_WhoActsIsDescribed(): void
    {
        $heading = 'Wer handelt';
        $pattern = '/^##[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^##[ \t]|\z)/msu';
        self::assertSame(1, preg_match($pattern, self::readGuide('dev'), $section), sprintf('The developer handbook has no section "%s".', $heading));
        $section = $section[2] ?? '';

        /** @var list<list<string>> $rows the cells of each table row below the header */
        $rows = [];
        foreach (explode("\n", $section) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '|') || preg_match('/^\|[\s:|-]+\|$/', $line) === 1) {
                continue;
            }
            $rows[] = array_map(trim(...), explode('|', trim($line, '|')));
        }
        self::assertNotEmpty($rows, sprintf('The section "%s" has no table.', $heading));
        self::assertSame(['Weg', 'Wer handelt'], array_shift($rows), sprintf('The table of "%s" has other columns.', $heading));

        // The way => who acts on it.
        $ways = [
            'Anfrage' => 'angemeldete Person',
            'Serverbefehl' => 'System',
            'geplante Aufgabe' => 'System',
            'Warteschlange' => 'System',
            'SetupCompleted' => 'System',
        ];
        foreach ($ways as $way => $actor) {
            $matching = array_filter($rows, static fn(array $cells): bool => count($cells) === 2 && mb_stripos($cells[0], $way) !== false && str_contains($cells[1], $actor));
            self::assertNotEmpty($matching, sprintf('The table of "%s" has no row saying that on "%s" %s acts.', $heading, $way, $actor));
        }

        $text = (string) preg_replace('/\s+/u', ' ', $section);
        self::assertStringContainsString('Eine Seite prüft das Recht, bevor sie Arbeit in die Warteschlange stellt', $text, sprintf('The section "%s" does not say that a page checks the right before it queues work.', $heading));
    }

    #[Test]
    public function DOC_11_ExampleCommandUsesNoPasswordService(): void
    {
        $guide = self::readGuide('dev');
        $heading = 'Worauf sich ein Modul verlassen kann';
        $pattern = '/^##[ \t]+' . preg_quote($heading, '/') . '[ \t]*(\{[^}\n]*\})?[ \t]*\n(.*?)(?=^##[ \t]|\z)/msu';
        self::assertSame(1, preg_match($pattern, $guide, $section), sprintf('The developer handbook has no section "%s".', $heading));

        preg_match_all('/^[ \t]*```[^\n]*\n(.*?)^[ \t]*```[ \t]*$/msu', $section[2] ?? '', $blocks);
        $commands = array_values(array_filter($blocks[1], static fn(string $block): bool => str_contains($block, '#[AsCommand(')));
        self::assertCount(1, $commands, sprintf('The section "%s" has not exactly one example command.', $heading));
        self::assertMatchesRegularExpression('/(?<![A-Za-z0-9_])AreaService(?![A-Za-z0-9_])/', $commands[0], 'The example command does not use AreaService.');

        $passwordServices = ServiceChapter::classes(ServiceChapter::cut($guide))['Einrichtung und Passwörter'] ?? [];
        self::assertNotEmpty($passwordServices, 'The chapter describes no services in "Einrichtung und Passwörter".');
        foreach ($passwordServices as $class) {
            $short = substr($class, (int) strrpos($class, '\\') + 1);
            self::assertDoesNotMatchRegularExpression('/(?<![A-Za-z0-9_])' . preg_quote($short, '/') . '(?![A-Za-z0-9_])/', $commands[0], sprintf('The example command uses %s.', $short));
        }
    }

    /** A chapter "Dienste zum Schreiben" with the subsection "Bereiche" holding one service table with $rows. */
    private static function plantedChapter(string $rows): string
    {
        return "## Dienste zum Schreiben\n\n### Bereiche\n\n| Dienst | Methoden | Prüft selbst |\n| --- | --- | --- |\n" . $rows . "\n\n## Danach\n";
    }

    /**
     * A row of $class naming its public methods as the code has them, without $left and with $extra.
     *
     * @param class-string $class
     */
    private static function plantedRow(string $class, ?string $left, ?string $extra): string
    {
        $methods = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), '__') && $method->getName() !== $left) {
                $methods[] = '`' . $method->getName() . '()`';
            }
        }
        if ($extra !== null) {
            $methods[] = '`' . $extra . '()`';
        }

        return sprintf('| `%s` | %s | Fragt das Recht. |', substr($class, strlen('Vereinshafen\\')), implode(', ', $methods));
    }

    /**
     * Asserts that one finding names every one of $needles.
     *
     * @param list<string> $needles
     * @param list<string> $findings
     */
    private static function assertFinding(array $needles, array $findings): void
    {
        $matching = array_filter($findings, static function (string $finding) use ($needles): bool {
            foreach ($needles as $needle) {
                if (!str_contains($finding, $needle)) {
                    return false;
                }
            }

            return true;
        });
        self::assertNotEmpty($matching, sprintf("No finding names %s; the findings:\n%s", implode(' and ', $needles), implode("\n", $findings)));
    }

    /**
     * Runs $test with the kernel of the tests holding only the fixture module $id, in a data directory of its own,
     * set up and removed by the base of the module tests.
     *
     * @param Closure(Kernel): void $test
     */
    private static function withModule(string $id, Closure $test): void
    {
        $modules = new class('module') extends ModuleTestCase {
            public function open(string $id): void
            {
                $this->setUp();
                self::install([$id]);
            }

            public function close(): void
            {
                $this->tearDown();
            }
        };
        $modules->open($id);
        try {
            $kernel = new TestKernel('test', false);
            try {
                $test($kernel);
            } finally {
                $kernel->shutdown();
            }
        } finally {
            $modules->close();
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
