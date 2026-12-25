<?php

namespace Vereinshafen\Core\Tests\Module;

use Closure;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\CsrfTokens;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class ModulePagesTest extends ModuleTestCase
{
    /** Seconds a take-over may take in a process of its own. */
    private const float TAKE_OVER_SECONDS = 60.0;

    /** Switching on runs the migrations of the module in a process of its own. */
    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_02_SwitchesAModuleInTheInterface(): void
    {
        self::install(on: [], off: ['alpha']);
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);

        // An account that is not the administrator is refused.
        self::assertRefused($client, $admin, 'GET', '/system/modules');
        self::assertRefused($client, $admin, 'POST', '/system/modules/alpha/enable');
        self::assertFalse(self::readState()->modules['alpha']->enabled, 'The refused account switched the module on.');

        self::useSwitch(self::clientOf($admin), from: false);
        $client = self::clientOf($admin);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);

        self::useSwitch($client, from: true);
        $client = self::clientOf($admin);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(404);
        self::assertNull(self::module($client->request('GET', '/system/modules'), 'alpha')->filter('input[type="checkbox"]')->attr('checked'));
    }

    #[Test]
    public function MOD_05_FaultyModuleIsShown(): void
    {
        $message = 'The service of the module cannot be built.';
        $state = self::install(on: ['alpha'], off: ['broken_service']);
        self::writeState($state->with(self::entry('broken_service')->asFaulty($message)));
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $faulty = self::module($page, 'broken_service')->text();
        self::assertStringContainsString('Fehlerhaft', $faulty);
        self::assertStringContainsString($message, $faulty);
        self::assertStringNotContainsString('Fehlerhaft', self::module($page, 'alpha')->text());

        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
    }

    /** Switching on starts the check of the module in a process of its own. */
    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_29_PageShowsTheSources(): void
    {
        // Kind on the page => the origin the fixture module "sources" names for it.
        $sources = [
            'Skripte' => 'https://scripts.example.org',
            'Stile' => 'https://styles.example.org',
            'Bilder' => 'https://images.example.org:8443',
            'Schriften' => 'https://fonts.example.org',
            'Daten' => 'https://data.example.org',
            'Rahmen' => 'https://frames.example.org',
        ];
        self::install(on: [], off: ['sources']);
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);

        foreach ([false, true] as $on) {
            $page = $client->request('GET', '/system/modules');
            self::assertResponseStatusCodeSame(200);
            $module = self::module($page, 'sources');
            self::assertSame($on, $module->filter('input[type="checkbox"]')->attr('checked') !== null, 'The switch shows the wrong position.');
            foreach ($sources as $kind => $origin) {
                self::assertStringContainsString($kind, $module->text(), sprintf('The page does not name the kind %s.', $kind));
                self::assertStringContainsString($origin, $module->text(), sprintf('The page does not show the server %s.', $origin));
            }
            if (!$on) {
                self::useSwitch($client, from: false, id: 'sources');
                $client = self::clientOf($admin);
            }
        }

        $unusable = self::writePackage('gamma');
        $composer = $unusable->path . '/composer.json';
        (new Filesystem())->dumpFile($composer, str_replace('"requires-core"', '"sources":{"script":["https://cdn.example.org/lib"]},"requires-core"', (new Filesystem())->readFile($composer)));
        $reason = InstalledModule::fromFolder($unusable->path)->sourcesProblem();
        self::assertNotNull($reason, 'The entry of the test is usable.');
        clearstatcache();

        $faulty = self::module($client->request('GET', '/system/modules'), 'gamma')->text();
        self::assertStringContainsString('Fehlerhaft', $faulty);
        self::assertStringContainsString($reason, $faulty);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_11_CopiedFolderIsFoundAndSwitchedOn(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        self::copyAlphaAs('gamma');

        self::useSwitch($client, from: false, id: 'gamma');

        $client = self::clientOf($admin);
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), 'The tables of the module are missing.');
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function MOD_11_UnusedCopyIsShown(): void
    {
        $delivered = self::writePackage('gamma', delivered: true);
        self::writeState((new ModuleState())->with(self::entry($delivered)));
        (new Filesystem())->mirror($delivered->path, self::dataDir() . '/modules/copied');
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $reason = self::readState()->rejected['modules/copied'] ?? null;
        self::assertNotNull($reason, 'The copy was not noticed.');
        $text = $page->filter('body')->text();
        self::assertStringContainsString('modules/copied', $text);
        self::assertStringContainsString($reason, $text);
        self::assertCount(0, $page->filter('input[type="checkbox"]'), 'The page has a switch for the copy or the core module.');
    }

    /** @return iterable<string, array{string, bool}> the address and how the module is stored, so that switching would change it */
    public static function switchAddresses(): iterable
    {
        yield 'disable' => ['/system/modules/alpha/disable', true];
        yield 'enable' => ['/system/modules/alpha/enable', false];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('switchAddresses')]
    public function MOD_17_DirectCallIsRefused(string $address, bool $stored): void
    {
        $folder = self::dataDir() . '/delivered/alpha';
        (new Filesystem())->symlink(dirname(__DIR__) . '/Fixtures/modules/alpha', $folder);
        self::writeState((new ModuleState())->with(self::entry(InstalledModule::fromFolder($folder, true), $stored)));
        $client = self::createClient();
        AdminFixture::logIn($client);
        $token = CsrfTokens::of($client, 'module-switch-alpha', '/system/modules');
        $stateJson = (new Filesystem())->readFile(self::dataDir() . '/modules.json');

        $client->request('POST', $address, ['_token' => $token]);

        self::assertResponseRedirects('/system/modules');
        self::assertSame($stateJson, (new Filesystem())->readFile(self::dataDir() . '/modules.json'), 'The direct call changed modules.json.');
        self::assertStringContainsString('Alpha gehört zur Anwendung und ist immer eingeschaltet.', $client->followRedirect()->filter('body')->text());
    }

    /** @return iterable<string, array{bool}> whether the folder of the running module was removed before it came back changed */
    public static function changedFolders(): iterable
    {
        yield 'folder changed with the same version' => [false];
        yield 'folder came back after it was removed' => [true];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('changedFolders')]
    public function MOD_23_ChangedFolderIsTakenOverOnThePage(bool $removed): void
    {
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        $gamma = self::moduleWithPage('gamma');
        self::writeState((new ModuleState())->with(self::storedEntry($gamma, 'gamma')));

        if ($removed) {
            $away = self::dataDir() . '/away';
            (new Filesystem())->rename($gamma->path, $away);
            self::openModulePage(self::clientOf($admin));
            self::waitForTakeOverEnd(self::TAKE_OVER_SECONDS);
            (new Filesystem())->rename($away, $gamma->path);
        }
        // The same version with new files: a page of its own and a migration.
        self::newModuleVersion($gamma, '1.0.0', self::itemMigration($gamma, 'gamma') + self::newPage($gamma, 'gamma'));

        self::openModulePage(self::clientOf($admin));
        self::waitForTakeOverEnd(self::TAKE_OVER_SECONDS);

        $entry = self::readState()->modules['gamma'];
        self::assertNull($entry->faulty, 'The take-over failed.');
        self::assertTrue($entry->enabled);
        self::assertFalse($entry->missing);
        $client = self::clientOf($admin);
        $client->request('GET', '/gamma/new');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('gamma new', $client->getResponse()->getContent());
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), 'The new migration did not run.');
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_23_NoTakeOverButton(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        $state = self::install(on: ['alpha']);
        $gamma = self::moduleWithPage('gamma');
        self::writeState($state->with(self::storedEntry($gamma, 'gamma')));
        self::newModuleVersion($gamma, '1.0.0', self::itemMigration($gamma, 'gamma'));

        $client = self::clientOf($admin);
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        try {
            self::module($page, 'gamma');
            $buttons = $page->filterXPath('//button | //input[@type="submit" or @type="button"] | //a')->each(
                static fn(Crawler $element): string => trim($element->text('') . ' ' . $element->attr('value'))
            );
            foreach ($buttons as $button) {
                self::assertStringNotContainsString('Übernehmen', $button, 'The module page has a button "Übernehmen".');
            }
        } finally {
            self::waitForTakeOverEnd(self::TAKE_OVER_SECONDS);
        }
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function HOST_12_UploadedModuleArrivesSwitchedOff(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        $container = $client->getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Technik', ['core.modules.manage']), 'member:1', null);
        $holder = new TestPrincipal('member:1');
        $without = new TestPrincipal('member:2');
        // The example module as its release builds it: one top folder "example".
        $archive = self::moduleZip(self::takeOutPackage(self::writePackage('example'), 'example'));

        $client->loginUser($admin, AdminFixture::FIREWALL);
        $without->during($client, static fn() => $client->request('POST', '/system/modules/upload', [], ['module' => self::archiveUpload($archive)]));
        self::assertResponseStatusCodeSame(403);
        self::assertArrayNotHasKey('example', self::readState()->modules, 'The upload without the right took the module in.');

        $client->loginUser($admin, AdminFixture::FIREWALL);
        $holder->during($client, static function () use ($client, $archive): void {
            self::sendUpload($client, self::archiveUpload($archive));
            self::assertResponseStatusCodeSame(303);
            $page = $client->followRedirect();
            self::assertResponseStatusCodeSame(200);
            self::assertNull(self::module($page, 'example')->filter('input[type="checkbox"]')->attr('checked'), 'The uploaded module is shown switched on.');
        });
        $entry = self::readState()->modules['example'] ?? null;
        self::assertNotNull($entry, 'The uploaded module is not registered.');
        self::assertFalse($entry->enabled);
        self::assertNull($entry->faulty);

        $client->loginUser($admin, AdminFixture::FIREWALL);
        $holder->during($client, static fn() => self::useSwitch($client, from: false, id: 'example'));
        self::assertTrue(self::readState()->modules['example']->enabled, 'The uploaded module was not switched on.');
    }

    /** @return iterable<string, array{Closure(string): UploadedFile}> the file sent, made from a path outside the data directory */
    public static function refusedUploads(): iterable
    {
        yield 'no ZIP' => [static function (string $folder): UploadedFile {
            (new Filesystem())->dumpFile($folder . '/modul.zip', 'This is no ZIP archive.');

            return new UploadedFile($folder . '/modul.zip', 'modul.zip', 'application/zip', null, true);
        }];
        yield 'over the limit of the server' => [static fn(string $folder): UploadedFile => new UploadedFile('', 'riesig.zip', 'application/zip', UPLOAD_ERR_INI_SIZE, true)];
    }

    /** @param Closure(string): UploadedFile $file */
    #[Test]
    #[DataProvider('refusedUploads')]
    public function HOST_15_RefusalIsShownAtTheField(Closure $file): void
    {
        self::install(on: [], off: ['alpha']);
        $client = self::createClient();
        AdminFixture::logIn($client);
        $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $before = self::serverFiles();

        $field = self::sendUpload($client, $file(self::outsideDir()));

        self::assertResponseStatusCodeSame(422);
        $input = $client->getCrawler()->filter(sprintf('input[type="file"][name="%s"]', $field));
        self::assertCount(1, $input, 'The answer does not show the upload field again.');
        $row = $input->closest('.mb-3');
        self::assertNotNull($row, 'The upload field stands in no form row.');
        $message = $row->filter('.invalid-feedback');
        self::assertCount(1, $message, 'No message stands at the upload field.');
        self::assertNotSame('', trim($message->text()));
        self::assertSame($before, self::serverFiles(), 'The refused upload changed the server.');
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_25_UninstallIsConfirmedOnThePage(): void
    {
        $state = self::install(on: ['alpha']);
        $gamma = self::writePackage('gamma');
        foreach (self::itemMigration($gamma, 'gamma') as $path => $content) {
            (new Filesystem())->dumpFile($gamma->path . '/' . $path, $content);
        }
        self::writeState($state->with(self::entry(InstalledModule::fromFolder($gamma->path), false)));
        self::manager()->enable('gamma');
        self::manager()->disable('gamma');
        $container = self::getContainer();
        // Counts that differ from each other: 2 granted rights, 3 adapted mail templates, 4 settings.
        AccessFixture::grant($container, AccessFixture::role($container, 'Technik', ['gamma.edit']), 'member:1', null);
        AccessFixture::grant($container, AccessFixture::role($container, 'Vorstand', ['gamma.edit']), 'member:2', null);
        $connection = self::connection();
        foreach (range(1, 3) as $number) {
            $connection->insert('core__mail_template', [$connection->quoteSingleIdentifier('key') => 'gamma.mail' . $number, 'subject' => 'Moin', 'body' => 'Willkommen']);
        }
        foreach (range(1, 4) as $number) {
            $connection->insert('core__setting', ['name' => 'gamma.setting' . $number, 'value' => 'blau', 'secret' => false], ['secret' => Types::BOOLEAN]);
        }

        self::ensureKernelShutdown();
        $client = self::createClient();
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, self::action(self::module($page, 'alpha'), 'Deinstallieren')->count(), 'A switched-on module offers "Deinstallieren".');
        $confirmation = self::perform($client, self::action(self::module($page, 'gamma'), 'Deinstallieren'));
        self::assertResponseStatusCodeSame(200);
        $folder = basename($gamma->path);
        $text = (string) preg_replace('/\s+/', ' ', $confirmation->filter('body')->text());
        self::assertStringContainsString('gamma__item', $text, 'The confirmation does not name the tables.');
        self::assertStringContainsString($folder, $text, 'The confirmation does not name the folder.');
        $counts = str_replace(['gamma__item', 'gamma__migration_versions', $folder], '', $text);
        foreach (['granted rights' => 2, 'adapted mail templates' => 3, 'settings' => 4] as $what => $count) {
            self::assertMatchesRegularExpression(sprintf('/(?<!\d)%d(?!\d)/', $count), $counts, sprintf('The confirmation does not name the %d %s.', $count, $what));
        }

        $stateJson = (new Filesystem())->readFile(self::dataDir() . '/modules.json');
        self::perform($client, self::action($confirmation, 'Abbrechen'));
        self::assertSame($stateJson, (new Filesystem())->readFile(self::dataDir() . '/modules.json'), '"Abbrechen" changed modules.json.');
        self::assertDirectoryExists($gamma->path);
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), '"Abbrechen" dropped the table.');

        $confirmation = $client->request('GET', '/system/modules/gamma/uninstall');
        self::assertResponseStatusCodeSame(200);
        $client->submit($confirmation->filter('form')->selectButton('Deinstallieren')->form());
        self::assertResponseRedirects('/system/modules');
        $page = $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('[data-module="gamma"]'), 'The uninstalled module is still listed.');
        self::assertArrayNotHasKey('gamma', self::readState()->modules);
        self::assertDirectoryDoesNotExist($gamma->path);
    }

    /** The links and buttons in $scope with this text. */
    private static function action(Crawler $scope, string $text): Crawler
    {
        return $scope->filterXPath(sprintf('descendant-or-self::a[normalize-space(.)="%1$s"] | descendant-or-self::button[normalize-space(.)="%1$s"] | descendant-or-self::input[@type="submit" and @value="%1$s"]', $text));
    }

    /** Follows the link or sends the form of the button, and returns the page it leads to. */
    private static function perform(KernelBrowser $client, Crawler $action): Crawler
    {
        self::assertCount(1, $action, 'The action is not there once.');
        if ($action->nodeName() === 'a') {
            $page = $client->click($action->link());
        } else {
            $page = $client->submit($action->form());
        }
        if ($client->getResponse()->isRedirection()) {
            $page = $client->followRedirect();
        }

        return $page;
    }

    /** The manager of an application started with the current modules.json. */
    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }

    private static function archiveUpload(string $archive): UploadedFile
    {
        return new UploadedFile($archive, basename($archive), 'application/zip', null, true);
    }

    /**
     * Sends the upload form of the module page with this file; returns the name of its file field.
     */
    private static function sendUpload(KernelBrowser $client, UploadedFile $upload): string
    {
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('form')->reduce(static fn(Crawler $form): bool => $form->filter('input[type="file"]')->count() === 1);
        self::assertCount(1, $form, 'The module page has not exactly one form with a file field.');
        $field = (string) $form->filter('input[type="file"]')->attr('name');
        $form = $form->form();

        parse_str(rawurlencode($field) . '=0', $files);
        array_walk_recursive($files, static function (mixed &$value) use ($upload): void {
            $value = $upload;
        });
        $client->request($form->getMethod(), $form->getUri(), $form->getPhpValues(), $files);

        return $field;
    }

    /**
     * The files and folders below the modules directory and run/, and modules.json.
     *
     * @return array<string, string> path => content, empty for a folder
     */
    private static function serverFiles(): array
    {
        $files = [];
        foreach (['modules', 'run'] as $folder) {
            if (!is_dir(self::dataDir() . '/' . $folder)) {
                continue;
            }
            foreach ((new Finder())->in(self::dataDir() . '/' . $folder)->ignoreDotFiles(false) as $file) {
                $files[$folder . '/' . $file->getRelativePathname()] = $file->isDir() ? '' : $file->getContents();
            }
        }
        $files['modules.json'] = (new Filesystem())->readFile(self::dataDir() . '/modules.json');
        ksort($files);

        return $files;
    }

    /** Opens the module page as the client, a fresh one that starts with the files as they are now. */
    private static function openModulePage(KernelBrowser $client): void
    {
        $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        self::ensureKernelShutdown();
    }

    /**
     * Files of a module of moduleWithPage() for a further page /<id>/new, which answers "<id> new"; its class is
     * new, so this process has not loaded it before.
     *
     * @return array<string, string> path in the package => content
     */
    private static function newPage(InstalledModule $module, string $id): array
    {
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));

        return [
            'config/routes.yaml' => "page:\n    resource: ../src/PageController.php\n    type: attribute\n\nnew:\n    resource: ../src/NewController.php\n    type: attribute\n",
            'config/services.yaml' => sprintf(
                "services:\n    _defaults:\n        autowire: true\n        autoconfigure: true\n\n    %s\\PageController: ~\n    %s\\NewController: ~\n",
                $namespace,
                $namespace
            ),
            'src/NewController.php' => sprintf(
                <<<'PHP'
                    <?php

                    namespace %1$s;

                    final class NewController extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
                    {
                        #[\Symfony\Component\Security\Http\Attribute\IsGranted('ROLE_ADMIN')]
                        #[\Symfony\Component\Routing\Attribute\Route('/new', name: %2$s, methods: ['GET'])]
                        public function index(): \Symfony\Component\HttpFoundation\Response
                        {
                            return new \Symfony\Component\HttpFoundation\Response(%3$s);
                        }
                    }

                    PHP,
                $namespace,
                var_export($id . '_new', true),
                var_export($id . ' new', true)
            ),
        ];
    }

    /** Puts a module like alpha, with its page and table, into the modules directory, under another id and namespace. */
    private static function copyAlphaAs(string $id): void
    {
        $module = self::writePackage($id);
        $name = substr((string) strrchr($module->manifest, '\\'), 1, -strlen('Module'));
        $names = ['Alpha' => $name, 'alpha' => $id];
        foreach ((new Finder())->files()->in(dirname(__DIR__) . '/Fixtures/modules/alpha') as $file) {
            (new Filesystem())->dumpFile($module->path . '/' . strtr($file->getRelativePathname(), $names), strtr($file->getContents(), $names));
        }
    }

    /** Sends the form of a module on the module page, whose switch stands at $from. */
    private static function useSwitch(KernelBrowser $client, bool $from, string $id = 'alpha'): void
    {
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $module = self::module($page, $id);
        self::assertSame($from, $module->filter('input[type="checkbox"]')->attr('checked') !== null, 'The switch shows the wrong position.');

        $client->submit($module->filter('form')->form());
        self::assertResponseRedirects('/system/modules');
    }

    private static function module(Crawler $page, string $id): Crawler
    {
        $module = $page->filter(sprintf('[data-module="%s"]', $id));
        self::assertCount(1, $module, sprintf('The page does not show the module "%s" once.', $id));

        return $module;
    }

    /** A new client, which sees the modules switched on by now. */
    private static function clientOf(Admin $admin): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);

        return $client;
    }

    /** An account that is not the administrator is refused. */
    private static function assertRefused(KernelBrowser $client, Admin $admin, string $method, string $path): void
    {
        $client->loginUser($admin, AdminFixture::FIREWALL);
        (new TestPrincipal('member:1'))->during($client, static fn() => $client->request($method, $path));
        self::assertResponseStatusCodeSame(403);
    }
}
