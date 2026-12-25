<?php

namespace Vereinshafen\Core\Tests\Setup;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;
use Vereinshafen\Fixture\Alpha\AlphaModule;

/**
 * The roles the setup leaves: "Mitglied", "Finanzprüfer" and "Vorstand",
 * held by nobody, and none in a restored installation.
 */
#[WritesPublicAssets]
final class SetupRolesTest extends BackupFixture
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/vereinshafen-setup-roles-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem())->remove($this->folder);
        }
    }

    protected static function modules(): array
    {
        return ['members', 'finance', 'mass_mail', 'login'];
    }

    #[Test]
    public function ROLE_09_SetupLeavesThreeRoles(): void
    {
        $this->runSetup();

        $registered = self::registeredKeys();
        self::assertContains('login.login', $registered, 'The login right is not registered.');
        self::assertContains('finance.read', $registered, 'The right to see the finances is not registered.');

        self::assertSame(['Finanzprüfer', 'Mitglied', 'Vorstand'], array_keys(self::roles()), 'The setup did not leave exactly the three roles.');
        $mitglied = self::roles()['Mitglied'];
        self::assertSame(['login.login'], $mitglied->rightKeys());
        self::assertFalse($mitglied->grantsAll());
        self::assertSame([], $mitglied->grantableRoles());

        $pruefer = self::roles()['Finanzprüfer'];
        self::assertSame(['finance.read'], $pruefer->rightKeys());
        self::assertFalse($pruefer->grantsAll());
        self::assertSame([], $pruefer->grantableRoles());

        $vorstand = self::roles()['Vorstand'];
        self::assertSame($registered, $vorstand->rightKeys(), '"Vorstand" does not hold every registered right.');
        self::assertTrue($vorstand->grantsAll(), '"Vorstand" may not grant all roles.');

        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM core__role_grant'), 'Somebody holds a role after the setup.');
    }

    #[Test]
    public function ROLE_09_RestoreCreatesNoRoles(): void
    {
        self::assertSame([], self::roles(), 'The installation to back up has roles.');
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, (new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:create')))->execute(['--output' => $archive]));

        $this->freshInstallation();
        self::assertSame(Command::SUCCESS, (new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:restore')))->execute(['file' => $archive]));

        self::assertSame([], self::roles(), 'The restore created roles.');
    }

    #[Test]
    public function ROLE_09_LaterRightNotAdded(): void
    {
        $this->runSetup();
        self::assertArrayHasKey('Vorstand', self::roles(), 'The setup left no role "Vorstand".');
        $before = self::roles()['Vorstand']->rightKeys();
        self::assertNotContains(AlphaModule::USE, $before);

        // The module "alpha" is switched on after the setup.
        self::install(on: [...static::modules(), 'alpha']);
        $this->client = self::createClient();
        self::assertContains(AlphaModule::USE, self::registeredKeys(), 'The right of the module switched on later is not registered.');

        $vorstand = self::roles()['Vorstand'];
        self::assertNotContains(AlphaModule::USE, $vorstand->rightKeys(), 'The right of a module switched on later was added to "Vorstand".');
        self::assertSame($before, $vorstand->rightKeys());
    }

    /** @return list<string> the keys of the rights registered now, sorted as Role::rightKeys() sorts them */
    private static function registeredKeys(): array
    {
        $keys = array_map(static fn(Right $right): string => $right->key, self::service(RightRegistry::class)->all());
        sort($keys);

        return $keys;
    }

    /** @return array<string, Role> every stored role by name, sorted by name */
    private static function roles(): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $roles = [];
        foreach ($entityManager->getRepository(Role::class)->findAll() as $role) {
            $roles[$role->getName()] = $role;
        }
        ksort($roles, SORT_STRING);

        return $roles;
    }
}
