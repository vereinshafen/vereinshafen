<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class ModulePagesTest extends ModuleTestCase
{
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
        self::writeState((new ModuleState())->with(self::entry($delivered, false)));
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
        // The only switch is the one of the delivered module.
        self::assertCount(1, self::module($page, 'gamma')->filter('input[type="checkbox"]'));
        self::assertCount(1, $page->filter('input[type="checkbox"]'));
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

    /**
     * Sends a request as an account that is not the administrator. Only the
     * administrator can log in so far, so the account takes the place of the
     * logged-in administrator before the controller is reached.
     */
    private static function assertRefused(KernelBrowser $client, Admin $admin, string $method, string $path): void
    {
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $client->disableReboot();
        $container = $client->getContainer();
        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $tokens = $container->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);

        $listener = static function (RequestEvent $event) use ($tokens): void {
            if ($event->isMainRequest()) {
                $member = new TestPrincipal('member:1');
                $tokens->setToken(new UsernamePasswordToken($member, AdminFixture::FIREWALL, $member->getRoles()));
            }
        };
        // The firewall listens with priority 8.
        $dispatcher->addListener(KernelEvents::REQUEST, $listener, 7);
        try {
            $client->request($method, $path);
        } finally {
            $dispatcher->removeListener(KernelEvents::REQUEST, $listener);
        }
        self::assertResponseStatusCodeSame(403);
    }
}
