<?php

namespace Vereinshafen\Core\Tests\Login;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Setup\SetupCompleted;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingService;

/**
 * Login with the roles as the setup makes them: they come from the event
 * SetupCompleted, never from the login role of the fixture.
 */
final class LoginRolesTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';

    protected static function modules(): array
    {
        return ['members', 'login', 'finance'];
    }

    /** @return iterable<string, array{list<string>, string}> the setup roles the member holds everywhere => what happens */
    public static function holdings(): iterable
    {
        yield '"Mitglied" logs in with own entries only' => [['Mitglied'], 'own entries'];
        yield '"Mitglied" and "Finanzprüfer" read two areas but do not book' => [['Mitglied', 'Finanzprüfer'], 'reads finances'];
        yield '"Finanzprüfer" alone cannot log in' => [['Finanzprüfer'], 'refused'];
        yield '"Vorstand" alone logs in' => [['Vorstand'], 'logs in'];
    }

    /** @param list<string> $roles */
    #[Test]
    #[DataProvider('holdings')]
    public function ROLE_09_SetupRolesDecideLogin(array $roles, string $outcome): void
    {
        $verein = $this->setupRoles();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, withRole: false);
        foreach ($roles as $name) {
            AccessFixture::grant(self::getContainer(), self::setupRole($name), self::key($member), null);
        }
        if ($outcome === 'reads finances') {
            $this->storeBookings($verein);
        }

        $this->logIn(self::EMAIL);
        if ($outcome === 'refused') {
            self::assertFalse(LoginForm::isLoggedIn($this->client), '"Finanzprüfer" alone lets the member log in.');

            return;
        }
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');

        if ($outcome === 'own entries') {
            $page = $this->client->request('GET', '/');
            self::assertResponseStatusCodeSame(200);
            $entries = array_values(array_unique(array_merge(
                $page->filter('#sidebar-menu .nav-link-title')->each(static fn(Crawler $entry): string => trim($entry->text())),
                $page->filter('.dropdown-menu .dropdown-item')->each(static fn(Crawler $entry): string => trim($entry->text())),
            )));
            self::assertEqualsCanonicalizing(['Übersicht', 'Passwort ändern', 'Zweiter Faktor', 'Abmelden'], $entries, 'The start page offers more than the own entries.');
        } elseif ($outcome === 'reads finances') {
            $page = $this->client->request('GET', '/finance');
            self::assertResponseStatusCodeSame(200);
            $rows = $page->filter('[data-list-row]')->each(static fn(Crawler $row): string => $row->text());
            foreach (['Beitrag Verein', 'Standgeld Hafen'] as $purpose) {
                self::assertCount(1, array_filter($rows, static fn(string $row): bool => str_contains($row, $purpose)), sprintf('The bookings do not show "%s" once.', $purpose));
            }
            $this->client->request('GET', '/finance/bookings/new');
            self::assertResponseStatusCodeSame(403, 'The member may book.');
        }
    }

    #[Test]
    public function ROLE_10_DeletedRoleEndsLogin(): void
    {
        $this->setupRoles();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, withRole: false);
        AccessFixture::grant(self::getContainer(), self::setupRole('Mitglied'), self::key($member), null);
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');

        ActsAs::bySystem(self::getContainer(), static fn() => self::service(RoleService::class)->delete(self::setupRole('Mitglied')));

        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The open session did not end with the deleted role.');
        $this->logIn(self::EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The member logs in again without a role that may log in.');
    }

    /** Makes the roles as the setup makes them, with an existing area; returns that area. */
    private function setupRoles(): Area
    {
        $area = AccessFixture::area(self::getContainer(), 'Verein');
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new SetupCompleted((int) $area->getId()));

        return $area;
    }

    private static function setupRole(string $name): Role
    {
        return self::stored(Role::class, ['name' => $name]);
    }

    /** A booking in the area of the setup and one in a second area, made by the administrator. */
    private function storeBookings(Area $verein): void
    {
        $hafen = AccessFixture::area(self::getContainer(), 'Hafen');
        $today = new DateTimeImmutable('today');
        $accounts = [
            'Beitrag Verein' => self::service(AccountService::class)->create('Vereinskonto', AccountKinds::BANK, self::stored(Area::class, ['id' => $verein->getId()]), 0, $today->modify('first day of january')),
            'Standgeld Hafen' => self::service(AccountService::class)->create('Hafenkasse', AccountKinds::CASH, self::stored(Area::class, ['id' => $hafen->getId()]), 0, $today->modify('first day of january')),
        ];
        self::service(EntityManagerInterface::class)->flush();
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken(self::admin(), AdminFixture::FIREWALL, self::admin()->getRoles()));
        foreach ($accounts as $purpose => $account) {
            self::assertInstanceOf(Account::class, $account);
            self::service(BookingService::class)->create(new BookingInput((int) $account->getId(), $today, 4500, 'Erika Musterfrau', $purpose));
        }
    }
}
