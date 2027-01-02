<?php

namespace Vereinshafen\Tests\Access;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class RightsTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string EMAIL = 'kassenwart@example.org';

    public function testIAM_05_WithoutRoleDashboardAndUserMenu(): void
    {
        $client = self::userClient();

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextSame('.card-title', 'Hallo, user@example.org');
        self::assertSame(['Dashboard'], self::texts($crawler->filter('aside .nav-link-title')->extract(['_text'])));
        $userMenu = $crawler->selectLink('Abmelden')->closest('.dropdown');
        self::assertNotNull($userMenu, 'The page has no user menu with "Abmelden".');
        self::assertSame(
            ['Passwort ändern', 'Hell', 'Dunkel', 'Automatisch', 'Abmelden'],
            self::texts($userMenu->filter('.dropdown-item')->extract(['_text']))
        );
    }

    public function testIAM_05_RoleOpensPagesOfItsRights(): void
    {
        $client = self::clientWithRoles(['app.users']);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $entries = self::texts($crawler->filter('aside .nav-link-title')->extract(['_text']));
        self::assertSame(['Dashboard', 'Benutzer', 'Einstellungen', 'Rollen'], $entries);
        self::assertSame(['/settings/roles'], $crawler->filter('aside #menu-settings a')->extract(['href']));
        foreach (['/users', '/settings/roles'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
        foreach (['/settings', '/settings/modules'] as $path) {
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }
    }

    public function testROLE_03_RightsOfSeveralRolesAddUp(): void
    {
        $client = self::clientWithRoles(['app.users'], ['app.settings']);

        foreach (['/users', '/settings'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
    }

    public function testROLE_13_RightOfDisabledModuleHasNoEffect(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        self::clientWithoutUser();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $role = self::createRole('Notizen', ['fixture.notes'], $user);

        self::assertTrue(self::isGranted($user, 'fixture.notes'), 'Refused while the module is enabled.');
        self::enableModules();
        self::assertFalse(self::isGranted($user, 'fixture.notes'), 'Granted while the module is disabled.');

        $stored = self::getContainer()->get(EntityManagerInterface::class)->find(Role::class, $role->getId());
        self::assertContains('fixture.notes', $stored?->getRights() ?? []);
    }

    /**
     * A client logged in as kassenwart@example.org, who holds one role for each list of rights.
     *
     * @param list<string> ...$rightsOfRoles names of the rights of each role
     */
    private static function clientWithRoles(array ...$rightsOfRoles): KernelBrowser
    {
        $client = self::clientWithoutUser();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        foreach ($rightsOfRoles as $number => $rights) {
            self::createRole('Rolle ' . $number, $rights, $user);
        }
        $client->loginUser($user);

        return $client;
    }

    /**
     * Boots the kernel anew on the enabled modules and asks whether the user, logged in, holds the right.
     */
    private static function isGranted(User $user, string $right): bool
    {
        self::bootKernel();
        $container = self::getContainer();
        $loggedIn = $container->get(EntityManagerInterface::class)->find(User::class, $user->getId());
        self::assertNotNull($loggedIn);
        $token = new UsernamePasswordToken($loggedIn, 'main', ['ROLE_USER']);
        $container->get('security.token_storage')->setToken($token);

        return $container->get(AuthorizationCheckerInterface::class)->isGranted($right);
    }

    /**
     * @param array<string> $texts
     *
     * @return list<string>
     */
    private static function texts(array $texts): array
    {
        return array_values(array_map(trim(...), $texts));
    }
}
