<?php

namespace Vereinshafen\Tests\Layout;

use DOMElement;
use DOMNode;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class PageMarkupTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testUI_29_TablesInTheirCards(): void
    {
        $faults = [];
        $tables = 0;
        foreach (self::pages() as $page => $crawler) {
            foreach ($crawler->filter('table') as $table) {
                assert($table instanceof DOMElement);
                ++$tables;
                $card = $table->parentNode;
                if (!$card instanceof DOMElement || !self::hasClass($card, 'card')) {
                    $faults[] = $page . ': a table is no direct child of a .card';
                    continue;
                }
                $missing = array_diff(['table', 'table-vcenter', 'card-table'], self::classes($table));
                if ($missing !== []) {
                    $faults[] = $page . ': a table lacks ' . implode(', ', $missing);
                }
                foreach ((new Crawler($card))->filter('form') as $form) {
                    $childOfCard = self::childOf($card, $form);
                    if ($childOfCard === null) {
                        continue;
                    }
                    if ($childOfCard !== $table && !self::hasClass($childOfCard, 'card-body')) {
                        $faults[] = $page . ': a form of a card with a table lies outside a .card-body of the card';
                    }
                }
            }
        }

        self::assertGreaterThan(0, $tables);
        self::assertSame([], array_values(array_unique($faults)));
    }

    public function testUI_30_NoMarginBelowButton(): void
    {
        $margins = ['mb-1', 'mb-2', 'mb-3', 'mb-4', 'mb-5'];
        $submitButton = 'button:not([type="button"]):not([type="reset"]), input[type="submit"]';
        $faults = [];
        $buttons = 0;
        foreach (self::pages() as $page => $crawler) {
            foreach ($crawler->filter('form') as $form) {
                assert($form instanceof DOMElement);
                foreach ((new Crawler($form))->filter($submitButton) as $button) {
                    assert($button instanceof DOMElement);
                    ++$buttons;
                    $childOfForm = self::childOf($form, $button);
                    assert($childOfForm !== null);
                    $elements = [$childOfForm, ...(new Crawler($childOfForm))->filter('*')];
                    foreach ($elements as $element) {
                        assert($element instanceof DOMElement);
                        $found = array_intersect($margins, self::classes($element));
                        if ($found !== []) {
                            $faults[] = $page . ': ' . implode(', ', $found) . ' around the button "'
                                . trim($button->textContent ?: $button->getAttribute('value')) . '"';
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(0, $buttons);
        self::assertSame([], array_values(array_unique($faults)));
    }

    /**
     * Every page the router has for GET, logged out and as the administrator, with the fixture module enabled, a
     * user holding a role in an area, and the parameters of the routes of users, roles and areas filled.
     *
     * @return array<string, Crawler> the pages by who requested which path
     */
    private static function pages(): array
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::clientWithoutUser();
        $user = self::createUser('user@example.org', false, self::PASSWORD);
        $role = self::createRole('Kassenwart', []);
        $area = self::createArea('Jugend');
        self::grantRole($role, $user, $area);
        $ids = ['users_' => $user->getId(), 'roles_' => $role->getId(), 'areas_' => $area->getId()];

        $router = self::getContainer()->get(RouterInterface::class);
        $paths = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getMethods() !== [] && !in_array('GET', $route->getMethods(), true)) {
                continue;
            }
            $variables = $route->compile()->getPathVariables();
            $prefix = strstr($name, '_', true);
            $id = $prefix === false ? null : $ids[$prefix . '_'] ?? null;
            if ($variables !== [] && $id === null) {
                self::fail('The walk over the pages cannot fill the parameters of route ' . $name);
            }
            $paths[] = $router->generate($name, array_fill_keys($variables, $id));
        }

        $pages = self::requestAll($client, 'logged out', $paths);
        // A second login on the same client needs a new session cookie.
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser(self::createUser('admin@example.org', true, self::PASSWORD));

        return $pages + self::requestAll($client, 'administrator', $paths);
    }

    /**
     * @param list<string> $paths
     *
     * @return array<string, Crawler> the pages that answered with success; a refusal or a redirect shows no page
     */
    private static function requestAll(KernelBrowser $client, string $who, array $paths): array
    {
        $pages = [];
        foreach ($paths as $path) {
            $crawler = $client->request('GET', $path);
            if ($client->getResponse()->isSuccessful()) {
                $pages[$who . ' GET ' . $path] = $crawler;
            }
        }

        return $pages;
    }

    /**
     * The child of $ancestor that holds $node, or $node itself when it is that child; null when $node does not lie
     * in $ancestor.
     */
    private static function childOf(DOMElement $ancestor, DOMNode $node): ?DOMElement
    {
        while ($node->parentNode !== null && $node->parentNode !== $ancestor) {
            $node = $node->parentNode;
        }

        return $node->parentNode === $ancestor && $node instanceof DOMElement ? $node : null;
    }

    /**
     * @return list<string>
     */
    private static function classes(DOMElement $element): array
    {
        return preg_split('/\s+/', $element->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function hasClass(DOMElement $element, string $class): bool
    {
        return in_array($class, self::classes($element), true);
    }
}
