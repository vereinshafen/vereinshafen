<?php

namespace Vereinshafen\Core\Tests\Menu;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;
use Vereinshafen\Core\Menu\MenuTwigExtension;

final class MenuTwigExtensionTest extends TestCase
{
    public const string READ = 'finance.read';
    public const string ACCOUNTS = 'finance.accounts';
    public const string CATEGORIES = 'finance.categories';
    public const string STATEMENT = 'finance.statement';
    public const string MEMBERS = 'members.read';

    #[Test]
    public function UI_07_ChildrenFollowTheirRights(): void
    {
        $all = [self::READ, self::ACCOUNTS, self::CATEGORIES, self::STATEMENT];
        self::assertSame(
            ['finance_account_index', 'finance_category_index', 'finance_statement'],
            self::childRoutes(self::entry(self::menu($all, 'core_dashboard'), 'finance_index')),
            'With all rights the entry does not show all its children.'
        );

        $own = self::entry(self::menu([self::READ], 'core_dashboard'), 'finance_index');
        self::assertNotNull($own, 'The entry does not show with its own right.');
        self::assertSame([], self::childRoutes($own), 'A child shows without its own right.');

        $child = self::entry(self::menu([self::CATEGORIES], 'core_dashboard'), 'finance_index');
        self::assertNotNull($child, 'The entry does not show when only the right of a child holds.');
        self::assertSame(['finance_category_index'], self::childRoutes($child), 'Not exactly the child with its right shows.');

        self::assertNull(self::entry(self::menu([self::MEMBERS], 'core_dashboard'), 'finance_index'), 'The entry shows although no right of it or its children holds.');
    }

    /** @return iterable<string, array{string, bool, bool, ?string, bool}> route of the page, entry marked, submenu open, marked child, other entry marked */
    public static function pages(): iterable
    {
        yield 'main page' => ['finance_index', true, true, null, false];
        yield 'child page' => ['finance_category_index', false, true, 'finance_category_index', false];
        yield 'child\'s form page' => ['finance_category_new', false, true, 'finance_category_index', false];
        yield 'activeRoutes page' => ['finance_statement_bookings', false, true, 'finance_statement', false];
        yield 'a page of another entry' => ['members_index', false, false, null, true];
        yield 'an exact page beats the family of another entry' => ['members_me', false, false, null, false];
    }

    #[Test]
    #[DataProvider('pages')]
    public function UI_07_SubmenuOpensOnItsPages(string $route, bool $marked, bool $open, ?string $markedChild, bool $otherMarked): void
    {
        $menu = self::menu([self::READ, self::ACCOUNTS, self::CATEGORIES, self::STATEMENT, self::MEMBERS], $route);

        $entry = self::entry($menu, 'finance_index');
        self::assertNotNull($entry);
        self::assertSame($marked, $entry['active'], 'The entry is marked wrongly.');
        self::assertSame($open, $entry['open'], 'The submenu is open or closed wrongly.');
        $markedChildren = array_values(array_map(
            static fn(array $child): string => $child['item']->route,
            array_filter($entry['children'], static fn(array $child): bool => $child['active'])
        ));
        self::assertSame($markedChild === null ? [] : [$markedChild], $markedChildren, 'Not exactly the expected child is marked.');

        $other = self::entry($menu, 'members_index');
        self::assertNotNull($other);
        self::assertSame($otherMarked, $other['active'], 'The other entry is marked wrongly.');
        self::assertFalse($other['open'], 'An entry without children is open.');

        $me = self::entry($menu, 'members_me');
        self::assertNotNull($me);
        self::assertSame($route === 'members_me', $me['active'], 'The entry of the page itself is marked wrongly.');
    }

    /**
     * The menu as the extension builds it for a principal with $rights on the page with $route.
     *
     * @param list<string> $rights
     *
     * @return list<array<string, mixed>>
     */
    private static function menu(array $rights, string $route): array
    {
        $contributor = new class implements MenuContributorInterface {
            public function items(): iterable
            {
                yield new MenuItem('menu', 'finance', 'finance_index', 'inbox', right: MenuTwigExtensionTest::READ, children: [
                    new MenuItem('account.title', 'finance', 'finance_account_index', 'inbox', right: MenuTwigExtensionTest::ACCOUNTS),
                    new MenuItem('category.title', 'finance', 'finance_category_index', 'inbox', right: MenuTwigExtensionTest::CATEGORIES),
                    new MenuItem('statement.title', 'finance', 'finance_statement', 'inbox', right: MenuTwigExtensionTest::STATEMENT, activeRoutes: ['finance_statement_bookings']),
                ]);
                yield new MenuItem('menu', 'members', 'members_index', 'users', order: 50, right: MenuTwigExtensionTest::MEMBERS);
                yield new MenuItem('menu', 'members', 'members_me', 'user', order: 60);
            }
        };
        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(
            static fn(mixed $attribute): bool => in_array($attribute, $rights, true)
        );
        $request = new Request();
        $request->attributes->set('_route', $route);
        $requests = new RequestStack();
        $requests->push($request);

        return (new MenuTwigExtension([$contributor], $authorization, $requests))->menu();
    }

    /**
     * The shown entry with $route, null when it does not show.
     *
     * @param list<array<string, mixed>> $menu
     *
     * @return array{item: MenuItem, active: bool, open: bool, children: list<array{item: MenuItem, active: bool}>}|null
     */
    private static function entry(array $menu, string $route): ?array
    {
        foreach ($menu as $section) {
            foreach ($section['items'] as $entry) {
                if ($entry['item']->route === $route) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * @param array{children: list<array{item: MenuItem, active: bool}>}|null $entry
     *
     * @return list<string>
     */
    private static function childRoutes(?array $entry): array
    {
        self::assertNotNull($entry, 'The entry does not show.');

        return array_map(static fn(array $child): string => $child['item']->route, $entry['children']);
    }
}
