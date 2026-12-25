<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** The other servers a module names in extra.vereinshafen.sources, in the policy of the pages. */
final class ModuleSourcesTest extends ModuleTestCase
{
    private static ?Admin $admin = null;

    /** @return iterable<string, array{string, string}> directive of the policy, the origin the fixture module "sources" names for it */
    public static function kinds(): iterable
    {
        yield 'script' => ['script-src', 'https://scripts.example.org'];
        yield 'style' => ['style-src', 'https://styles.example.org'];
        yield 'image' => ['img-src', 'https://images.example.org:8443'];
        yield 'font' => ['font-src', 'https://fonts.example.org'];
        yield 'connect' => ['connect-src', 'https://data.example.org'];
        yield 'frame' => ['frame-src', 'https://frames.example.org'];
    }

    #[Test]
    #[DataProvider('kinds')]
    public function MOD_29_SourcesOfSwitchedOnModulesAreAllowed(string $directive, string $origin): void
    {
        self::$admin = null;
        self::install(on: ['sources']);
        foreach (self::policies(self::createClient()) as $page => $policy) {
            self::assertContains($origin, $policy[$directive] ?? [], sprintf('The page %s does not allow the origin in %s.', $page, $directive));
        }

        self::install(on: [], off: ['sources']);
        foreach (self::policies(self::createClient()) as $page => $policy) {
            foreach ($policy as $name => $values) {
                self::assertNotContains($origin, $values, sprintf('The page %s allows the origin of the switched-off module in %s.', $page, $name));
            }
        }
    }

    /**
     * The policy of the login page and, logged in as the administrator, of the module page.
     *
     * @return array<string, array<string, list<string>>> page => directive => its values
     */
    private static function policies(KernelBrowser $client): array
    {
        $policies = [];
        // The administrator is made once, before the first page: without one every page leads to the setup.
        // The database keeps it for the second pass.
        self::$admin ??= AdminFixture::create($client);
        foreach (['/login', '/system/modules'] as $page) {
            if ($page === '/system/modules') {
                $client->loginUser(self::$admin, AdminFixture::FIREWALL);
            }
            $client->request('GET', $page);
            self::assertResponseStatusCodeSame(200);
            $header = $client->getResponse()->headers->get('Content-Security-Policy');
            self::assertNotNull($header, sprintf('The page %s has no policy.', $page));
            $policy = [];
            foreach (explode(';', $header) as $part) {
                $words = preg_split('/\s+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if ($words !== []) {
                    $policy[strtolower(array_shift($words))] = $words;
                }
            }
            $policies[$page] = $policy;
        }

        return $policies;
    }
}
