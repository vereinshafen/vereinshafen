<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingRefusedException;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Intake\Intake;

/**
 * Base of the tests of the module "finance", which runs alone; the starter
 * list of categories is there. Accounts, categories, bookings and intakes are
 * written through the entities, not the services.
 */
abstract class FinanceTestCase extends MembersTestCase
{
    /** The day the accounts of the tests begin; their bookings count from it. */
    protected const string OPENED = '2025-01-01';

    protected static function modules(): array
    {
        return ['finance'];
    }

    /** The area with this name, created when it is not there yet. */
    protected static function area(string $name = 'Verein'): Area
    {
        $area = self::service(EntityManagerInterface::class)->getRepository(Area::class)->findOneBy(['name' => $name]);

        return $area ?? AccessFixture::area(self::getContainer(), $name);
    }

    /** @param Area|null $area null: "Verein" */
    protected static function storeAccount(string $name = 'Girokonto', ?Area $area = null, AccountKind $kind = AccountKind::Bank, int $openingCents = 0, string $openedOn = self::OPENED): Account
    {
        return self::store(new Account($name, $kind, self::current($area ?? self::area()), $openingCents, new DateTimeImmutable($openedOn)));
    }

    /** The name must not be one of the starter list; the position puts it behind that list. */
    protected static function storeCategory(string $name, CategoryKind $kind = CategoryKind::Expense, int $position = 50, ?TaxSphere $sphere = null): Category
    {
        return self::store(new Category($name, $kind, $position, $sphere));
    }

    /**
     * @param Account|null                          $account null only for an area transfer, which needs $parts
     * @param int                                   $cents   signed, an expense is negative
     * @param list<array{Area, Category|null, int}> $parts   area, category and signed cents; empty: one part with the area of the account
     */
    protected static function storeBooking(
        ?Account $account,
        int $cents,
        string $bookedOn = '2025-02-01',
        string $purpose = 'Testbuchung',
        string $counterparty = '',
        array $parts = [],
        BookingKind $kind = BookingKind::Regular,
    ): Booking {
        $account = $account === null ? null : self::current($account);
        if ($parts === []) {
            self::assertNotNull($account, 'A booking without an account needs its parts.');
            $parts = [[$account->getArea(), null, $cents]];
        }
        $booking = new Booking($kind, $account, new DateTimeImmutable($bookedOn), $cents, $counterparty, $purpose);
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist($booking);
        $stored = [];
        foreach ($parts as [$area, $category, $partCents]) {
            $part = new BookingPart($booking, self::current($area), $category === null ? null : self::current($category), $partCents);
            $entityManager->persist($part);
            $stored[] = $part;
        }
        $booking->replaceParts($stored);

        return self::store($booking);
    }

    /** An import into the account; without $closingCents it states no closing balance. */
    protected static function storeIntake(Account $account, ?int $closingCents = null, ?string $closingOn = null): Intake
    {
        return self::store(new Intake(
            self::current($account),
            'test',
            'umsaetze.xml',
            AdminFixture::USERNAME,
            $closingCents,
            $closingOn === null ? null : new DateTimeImmutable($closingOn)
        ));
    }

    /**
     * An account that holds these rights in each of the areas, without an area everywhere.
     * Another call with the same key adds other rights to it.
     *
     * @param non-empty-string $key
     * @param list<string>     $rights
     */
    protected static function principal(string $key, array $rights, Area ...$areas): TestPrincipal
    {
        $container = self::getContainer();
        $role = AccessFixture::role($container, $key . ' ' . implode(' ', $rights), $rights);
        foreach ($areas === [] ? [null] : $areas as $area) {
            AccessFixture::grant($container, $role, $key, $area === null ? null : self::current($area));
        }

        return new TestPrincipal($key);
    }

    /**
     * Calls of services are made by this account from now on, null: by the
     * administrator. Holds until the next request.
     */
    protected static function actAs(?TestPrincipal $principal = null): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $user = $principal ?? self::stored(Admin::class, ['username' => AdminFixture::USERNAME]);
        $tokens->setToken(new UsernamePasswordToken($user, AdminFixture::FIREWALL, $user->getRoles()));
    }

    /**
     * Makes the call and returns why it was refused, null when it was not.
     * Read only afterwards: a refusal may leave the entity manager closed.
     *
     * @param callable(): mixed $call
     */
    protected static function refusalOf(callable $call): ?BookingRefusal
    {
        try {
            $call();
        } catch (BookingRefusedException $exception) {
            return $exception->reason;
        }

        return null;
    }

    /**
     * Sends one request as this account.
     *
     * @param array<string, mixed> $values the fields of a form
     */
    protected function requestAs(TestPrincipal $principal, string $path, string $method = 'GET', array $values = []): Crawler
    {
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $principal->during($this->client, fn() => $this->client->request($method, $path, $values));

        return $this->client->getCrawler();
    }

    /** The only row of the list on the page with this text. */
    protected static function listRow(string $text, Crawler $page): Crawler
    {
        $rows = $page->filter('[data-list-row]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $text));
        self::assertCount(1, $rows, sprintf('The list does not show "%s" once.', $text));

        return $rows;
    }

    /** The link leads to the list of bookings, filtered by this account and nothing else. */
    protected static function assertLeadsToBookingsOf(Account $account, Crawler $link): void
    {
        self::assertCount(1, $link, 'There is not exactly one link.');
        $url = parse_url((string) $link->attr('href'));
        self::assertIsArray($url);
        self::assertSame('/finance', $url['path'] ?? null);
        parse_str($url['query'] ?? '', $query);
        self::assertSame(['filters' => ['account' => (string) $account->getId()]], $query);
    }

    /**
     * The same entity in the entity manager of now: the given one may come
     * from before a request, which has an entity manager of its own.
     *
     * @template T of Account|Area|Category
     *
     * @param T $entity
     *
     * @return T
     */
    private static function current(object $entity): object
    {
        $found = self::service(EntityManagerInterface::class)->find($entity::class, $entity->getId());
        self::assertInstanceOf($entity::class, $found);

        return $found;
    }
}
