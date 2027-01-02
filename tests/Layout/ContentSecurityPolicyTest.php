<?php

namespace Vereinshafen\Tests\Layout;

use DOMElement;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class ContentSecurityPolicyTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_15_OnePolicyWithNoncePerRequest(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $policies = [
            'start' => self::requestPageWithScripts($client, '/'),
            'fixture' => self::requestPageWithScripts($client, '/fixture')
        ];
        $client->request('GET', '/page-that-does-not-exist');
        self::assertResponseStatusCodeSame(404);
        $policies['not found'] = self::policy($client);
        $policies['start again'] = self::requestPageWithScripts($client, '/');

        $nonces = array_column($policies, 'nonce');
        self::assertCount(count($policies), array_unique($nonces), 'Every request gets a nonce of its own.');
        $distinctPolicies = array_unique(array_column($policies, 'withoutNonce'));
        self::assertCount(1, $distinctPolicies, 'Every page carries the same policy.');
    }

    /**
     * Requests the page and checks that every script tag carries the nonce
     * of its policy.
     *
     * @return array{nonce: string, withoutNonce: string}
     */
    private static function requestPageWithScripts(KernelBrowser $client, string $path): array
    {
        $crawler = $client->request('GET', $path);
        self::assertResponseIsSuccessful();
        $policy = self::policy($client);

        $scripts = $crawler->filter('script');
        self::assertGreaterThan(0, $scripts->count(), $path);
        foreach ($scripts as $script) {
            self::assertInstanceOf(DOMElement::class, $script);
            self::assertSame($policy['nonce'], $script->getAttribute('nonce'), $path);
        }

        return $policy;
    }

    /**
     * Checks the policy of the response: scripts only from the installation
     * and with a nonce, images from the installation and as data:, no host
     * in any directive.
     *
     * @return array{nonce: string, withoutNonce: string}
     */
    private static function policy(KernelBrowser $client): array
    {
        $policy = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        $scriptSrc = "~(?:^|;)\\s*script-src 'self' 'nonce-([A-Za-z0-9+/]+={0,2})'\\s*(?:;|$)~";
        if (preg_match($scriptSrc, $policy, $match) !== 1) {
            self::fail('No script-src with the installation and a nonce: ' . $policy);
        }

        $imageSources = null;
        foreach (explode(';', $policy) as $directive) {
            $sources = preg_split('/\s+/', trim($directive), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $name = array_shift($sources);
            if ($name === 'img-src') {
                $imageSources = $sources;
                $sources = array_diff($sources, ['data:']);
            }
            foreach ($sources as $source) {
                self::assertMatchesRegularExpression("/^'[^']+'$/", $source, 'A host in the policy: ' . $policy);
            }
        }
        $imagesMessage = 'Images only from the installation and as data: ' . $policy;
        self::assertEqualsCanonicalizing(["'self'", 'data:'], $imageSources, $imagesMessage);

        return ['nonce' => $match[1], 'withoutNonce' => str_replace($match[1], '', $policy)];
    }
}
