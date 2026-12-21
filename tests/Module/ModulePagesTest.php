<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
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
        $token = self::token($client, 'module-switch-alpha');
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

    /** A token of the session of the client; the page has no form for a core module that would carry it. */
    private static function token(KernelBrowser $client, string $id): string
    {
        $client->disableReboot();
        $value = null;
        $listener = static function () use ($id, &$value): void {
            $tokens = self::getContainer()->get(CsrfTokenManagerInterface::class);
            self::assertInstanceOf(CsrfTokenManagerInterface::class, $tokens);
            $value ??= $tokens->getToken($id)->getValue();
        };
        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::CONTROLLER, $listener);
        try {
            $client->request('GET', '/system/modules');
        } finally {
            $dispatcher->removeListener(KernelEvents::CONTROLLER, $listener);
            $client->enableReboot();
        }
        self::assertResponseStatusCodeSame(200);
        self::assertIsString($value);

        return $value;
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
