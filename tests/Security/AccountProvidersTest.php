<?php

namespace Vereinshafen\Core\Tests\Security;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleUpdater;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Fixture\Accounts\AccountsBundle;
use Vereinshafen\Fixture\Accounts\OutsideAccountProvider;

/**
 * Login accounts come only from the core and the core modules (SEC-17): the
 * fixture module `accounts` comes from outside and answers the
 * administrator's e-mail address with an account of its own.
 */
final class AccountProvidersTest extends LoginTestCase
{
    private const string REASON = 'only the core and the core modules';

    /** @return iterable<string, array{Closure(): array{string|InstalledModule, string, string}}> the module, its id and the class of its provider */
    public static function foreignProviders(): iterable
    {
        yield 'the provider tagged with priority 1000' => [static function (): array {
            self::setPackages(...[...self::modules(), 'accounts']);

            return ['accounts', 'accounts', OutsideAccountProvider::class];
        }];
        yield 'a provider that implements the interface and is tagged without a priority' => [static function (): array {
            $module = self::writePackage('plain_accounts');
            $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
            $filesystem = new Filesystem();
            $filesystem->dumpFile($module->path . '/src/PlainAccountProvider.php', sprintf(
                <<<'PHP'
                    <?php

                    namespace %s;

                    final class PlainAccountProvider implements \Vereinshafen\Core\Security\AccountProviderInterface
                    {
                        public function loadByLogin(string $login): null
                        {
                            return null;
                        }

                        public function loadByKey(string $key): null
                        {
                            return null;
                        }
                    }

                    PHP,
                $namespace
            ));
            $filesystem->dumpFile($module->path . '/config/services.yaml', sprintf(
                "services:\n    %s\\PlainAccountProvider:\n        tags: ['vereinshafen.account_provider']\n",
                $namespace
            ));

            return [InstalledModule::fromFolder($module->path), 'plain_accounts', $namespace . '\\PlainAccountProvider'];
        }];
    }

    /** @param Closure(): array{string|InstalledModule, string, string} $foreign */
    #[Test]
    #[DataProvider('foreignProviders')]
    public function SEC_17_ForeignProviderRefused(Closure $foreign): void
    {
        [$module, $id, $class] = $foreign();
        self::writeState(self::readState()->with(self::entry($module, false)));

        $status = self::manager()->enable($id);

        self::assertSame(ModuleCondition::Faulty, $status->condition, (string) $status->message);
        self::assertStringContainsString($class, (string) $status->message);
        self::assertStringContainsString(self::REASON, (string) $status->message);
        $entry = self::readState()->modules[$id];
        self::assertFalse($entry->enabled, 'The module with login accounts was switched on.');
        self::assertStringContainsString($class, (string) $entry->faulty);
        self::assertStringContainsString(self::REASON, (string) $entry->faulty);
    }

    #[Test]
    public function SEC_17_AdministratorAskedFirst(): void
    {
        self::setPackages(...[...self::modules(), 'accounts']);
        self::writeState(self::readState()->with(self::entry('accounts')));

        // A normal start with the module entered as switched on.
        $this->client = self::createClient();
        self::assertContains(
            AccountsBundle::class,
            array_map(static fn(object $bundle): string => $bundle::class, array_values(self::$kernel?->getBundles() ?? [])),
            'The module accounts does not run.'
        );

        $this->logIn(AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), "The administrator's password does not log in with the administrator's address.");
        $tokens = $this->client->getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        self::assertSame('admin', $tokens->getToken()?->getUserIdentifier(), 'The session does not belong to the administrator.');
    }

    #[Test]
    public function SEC_17_UpdateSwitchesOffForeignProvider(): void
    {
        self::setPackages(...[...self::modules(), 'accounts']);
        self::writeState(self::readState()->with(self::entry('accounts')));

        self::bootKernel(['withoutModules' => true]);
        $updater = self::getContainer()->get(ModuleUpdater::class);
        self::assertInstanceOf(ModuleUpdater::class, $updater);
        $updater->update();

        $modules = self::readState()->modules;
        self::assertFalse($modules['accounts']->enabled, 'The update left the module with login accounts on.');
        self::assertStringContainsString(OutsideAccountProvider::class, (string) $modules['accounts']->faulty);
        self::assertStringContainsString(self::REASON, (string) $modules['accounts']->faulty);
        foreach (self::modules() as $id) {
            self::assertTrue($modules[$id]->enabled, sprintf('The update switched off %s.', $id));
            self::assertNull($modules[$id]->faulty, sprintf('The update marked %s faulty.', $id));
        }
    }

    #[Test]
    public function SEC_17_UnloadableClassSkipped(): void
    {
        // A service whose interface is not installed, as Symfony's TransMethodVisitor in a --no-dev install;
        // written by writePackage() to the system temp folder, where the linter does not read it.
        $unloadable = static function (string $namespace): string {
            return sprintf(
                "<?php\n\nnamespace %s;\n\nfinal class Unloadable implements \\Vereinshafen\\Fixture\\NotInstalled\\NodeVisitor\n{\n}\n",
                $namespace
            );
        };
        $service = static fn(string $namespace): string => sprintf("    %s\\Unloadable:\n        class: %1\$s\\Unloadable\n", $namespace);

        $plain = self::writePackage('unloadable');
        $namespace = substr($plain->manifest, 0, (int) strrpos($plain->manifest, '\\'));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($plain->path . '/src/Unloadable.php', $unloadable($namespace));
        $filesystem->dumpFile($plain->path . '/config/services.yaml', "services:\n" . $service($namespace));
        self::writeState(self::readState()->with(self::entry(InstalledModule::fromFolder($plain->path), false)));

        $status = self::manager()->enable('unloadable');
        self::assertSame(ModuleCondition::On, $status->condition, 'A class that cannot be loaded stopped the build: ' . $status->message);

        $foreign = self::writePackage('unloadable_accounts');
        $namespace = substr($foreign->manifest, 0, (int) strrpos($foreign->manifest, '\\'));
        $filesystem->dumpFile($foreign->path . '/src/Unloadable.php', $unloadable($namespace));
        $filesystem->dumpFile($foreign->path . '/src/PlainAccountProvider.php', sprintf(
            <<<'PHP'
                <?php

                namespace %s;

                final class PlainAccountProvider implements \Vereinshafen\Core\Security\AccountProviderInterface
                {
                    public function loadByLogin(string $login): null
                    {
                        return null;
                    }

                    public function loadByKey(string $key): null
                    {
                        return null;
                    }
                }

                PHP,
            $namespace
        ));
        $filesystem->dumpFile($foreign->path . '/config/services.yaml', sprintf(
            "services:\n%s    %s\\PlainAccountProvider:\n        tags: ['vereinshafen.account_provider']\n",
            $service($namespace),
            $namespace
        ));
        self::writeState(self::readState()->with(self::entry(InstalledModule::fromFolder($foreign->path), false)));

        $status = self::manager()->enable('unloadable_accounts');
        self::assertSame(ModuleCondition::Faulty, $status->condition, (string) $status->message);
        self::assertStringContainsString($namespace . '\\PlainAccountProvider', (string) $status->message);
        self::assertStringContainsString(self::REASON, (string) $status->message);
    }

    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }
}
