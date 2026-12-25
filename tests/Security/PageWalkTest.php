<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\RouterInterface;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\PageWalk;

/** The walk over every page and Live Component finds each one that does not say who may reach it (SEC-06, SEC-07). */
final class PageWalkTest extends MembersTestCase
{
    /** The pages a visitor reaches, each with the reason it needs no login. */
    private const array PUBLIC_PAGES = [
        'core_login' => 'the login itself',
        'core_setup' => 'creates the administrator before there is any account',
        'core_setup_restore' => 'restores a backup before there is any account',
        'core_setup_restore_upload' => 'takes the backup file of the restore before there is any account',
        'core_setup_restore_start' => 'starts the restore before there is any account',
        'core_setup_restore_advance' => 'runs the restore on before there is any account',
        'core_cron' => 'called by the cron job of the web space, guarded by its token',
        'login_forgotten' => 'asks for a new password, for someone who cannot log in',
        'login_reset' => 'sets a new password, guarded by the token of the mail',
        'login_invitation' => 'sets the first password, guarded by the token of the invitation',
        'members_me_email' => 'confirms a new e-mail address, guarded by the token of the mail',
        'census_hello' => 'the public page of the fixture module census, which plants one of each extension point',
        'acting_book' => 'the public page of the fixture module acting, which leaves the refusal of a visitor to the booking service',
    ];

    /** Fixture modules the walk over all modules leaves out, with the reason. */
    private const array NOT_WALKED = [
        'careless' => 'its faults are planted for the walk over careless alone',
        'accounts' => 'the core refuses its account provider (SEC-17)',
        'foreign' => 'stops the setup',
        'broken_fatal' => 'cannot run',
        'broken_service' => 'cannot run',
        'broken_template' => 'cannot run',
    ];

    private const string CARELESS_PREFIX = 'careless_';

    /** @var array<string, list<string>> findings of a walk, by its modules and prefix; the walks are shared by the tests */
    private static array $walks = [];

    #[Test]
    public function SEC_07_PublicPagesAreNamed(): void
    {
        $findings = $this->walkOverAll();

        self::assertEqualsCanonicalizing(array_keys(self::PUBLIC_PAGES), self::publicRoutes(), 'The public pages of the application are not those of the list.');
        self::assertSame([], $findings, 'The walk over all modules found pages that do not say who may reach them.');
    }

    #[Test]
    public function SEC_07_LoginOnlyAccountReachesOnlyMarked(): void
    {
        $findings = $this->walkOverAll();

        self::assertSame([], self::ofKind($findings, PageWalk::LOGIN_ALONE), 'An account with only the login right reaches pages that are not login_only.');
        self::assertSame([], self::ofKind($findings, PageWalk::NAMES_NO_RIGHT), 'Pages or Live Components name no right.');
    }

    #[Test]
    public function SEC_07_WalkNamesPageWithoutRight(): void
    {
        self::assertContains('careless_open: ' . PageWalk::NAMES_NO_RIGHT, $this->walkOverCareless());
    }

    #[Test]
    public function SEC_07_WalkNamesUnnamedPublicPage(): void
    {
        self::assertContains('careless_public: ' . PageWalk::PUBLIC_NOT_NAMED, $this->walkOverCareless());
    }

    #[Test]
    public function SEC_07_WalkNamesPageReachedByLogin(): void
    {
        self::assertContains('careless_login_right: ' . PageWalk::LOGIN_ALONE, $this->walkOverCareless());
    }

    #[Test]
    public function SEC_06_WalkNamesComponentWithoutRight(): void
    {
        $findings = $this->walkOverCareless();

        self::assertContains('Careless:Open: ' . PageWalk::NAMES_NO_RIGHT, $findings);
        self::assertNotContains('Careless:Guarded: ' . PageWalk::NAMES_NO_RIGHT, $findings, 'The walk names a Live Component that names its right.');
    }

    /** @return list<string> */
    private function walkOverAll(): array
    {
        $root = dirname(__DIR__, 2);
        $modules = [];
        foreach ([$root . '/core-modules', $root . '/tests/Fixtures/modules'] as $parent) {
            foreach (glob($parent . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
                $id = basename($folder);
                if (!array_key_exists($id, self::NOT_WALKED)) {
                    $modules[] = $id;
                }
            }
        }

        return $this->walk($modules, self::PUBLIC_PAGES, null);
    }

    /** @return list<string> */
    private function walkOverCareless(): array
    {
        return $this->walk(['members', 'login', 'careless'], [], self::CARELESS_PREFIX);
    }

    /**
     * Runs the modules, a required one before those that require it; the walk over them runs once for all tests.
     *
     * @param list<string>          $modules
     * @param array<string, string> $publicPages
     *
     * @return list<string>
     */
    private function walk(array $modules, array $publicPages, ?string $prefix): array
    {
        $key = implode(',', $modules) . '|' . $prefix;
        $modules = self::requiredFirst(self::install(on: $modules));
        self::install(on: $modules);
        $this->client = self::createClient();
        foreach ($modules as $id) {
            self::service(MigrationRunner::class)->migrate($id);
        }

        $kernel = $this->client->getKernel();
        self::assertInstanceOf(Kernel::class, $kernel);
        $running = $kernel->registeredModules()->modules;
        foreach ($modules as $id) {
            self::assertTrue(isset($running[$id]) && $running[$id]->enabled && $running[$id]->faulty === null, sprintf('The module "%s" does not run: %s', $id, $running[$id]->faulty ?? 'not registered'));
        }

        self::$walks[$key] ??= (new PageWalk($this->client))->findings($publicPages, $prefix);

        return self::$walks[$key];
    }

    /** @return list<string> */
    private static function requiredFirst(ModuleState $state): array
    {
        $ordered = [];
        $left = $state->modules;
        while ($left !== []) {
            $before = count($left);
            foreach ($left as $id => $entry) {
                if (array_diff($entry->requires, $ordered) === []) {
                    $ordered[] = (string) $id;
                    unset($left[$id]);
                }
            }
            self::assertLessThan($before, count($left), 'The required modules of ' . implode(', ', array_keys($left)) . ' are missing.');
        }

        return $ordered;
    }

    /** @return list<string> the routes of the running application marked public */
    private static function publicRoutes(): array
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $public = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getOption('public') === true) {
                $public[] = $name;
            }
        }

        return $public;
    }

    /**
     * @param list<string> $findings
     *
     * @return list<string>
     */
    private static function ofKind(array $findings, string $kind): array
    {
        return array_values(array_filter($findings, static fn(string $finding): bool => str_ends_with($finding, ': ' . $kind)));
    }
}
