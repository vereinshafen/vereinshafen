<?php

namespace Vereinshafen\Core\Tests\Interface;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class BrandTest extends WebTestCase
{
    #[Test]
    public function UI_06_LoginPage(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        $page = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        self::assertBrandShowsLogo($page, self::logoUrl($client));
    }

    #[Test]
    public function UI_06_Menu(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::assertBrandShowsLogo($page, self::logoUrl($client));
    }

    #[Test]
    public function UI_06_TabIcon(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $logo = self::logoUrl($client);

        $heads = [];
        $heads['login'] = $client->request('GET', '/login')->filter('head');
        self::assertResponseIsSuccessful();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $heads['dashboard'] = $client->request('GET', '/')->filter('head');
        self::assertResponseIsSuccessful();

        foreach ($heads as $name => $head) {
            self::assertCount(1, $head->filter(sprintf('link[rel="icon"][type="image/svg+xml"][href="%s"]', $logo)), sprintf('The %s page does not name the logo as SVG tab icon.', $name));
            self::assertCount(1, $head->filter('link[rel="icon"][href="/favicon.ico"]'), sprintf('The %s page does not name /favicon.ico as fallback.', $name));
        }

        $client->request('GET', $logo);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
        $svg = (string) $client->getInternalResponse()->getContent();
        self::assertStringContainsString('<svg', $svg);
    }

    /**
     * The brand is the nearest element around the logo image that holds the
     * word mark; it shows no inline icon (the former anchor) any more.
     */
    private static function assertBrandShowsLogo(Crawler $page, string $logo): void
    {
        $images = $page->filterXPath(sprintf('//img[@src="%s"]', $logo));
        self::assertGreaterThanOrEqual(1, $images->count(), 'The page shows no logo image.');

        $brand = $page->filterXPath(sprintf('//img[@src="%s"]/ancestor::*[contains(normalize-space(.), "Vereinshafen")][1]', $logo));
        self::assertCount(1, $brand, 'The logo does not stand beside the word mark "Vereinshafen".');
        self::assertCount(0, $brand->filter('svg'), 'The brand still shows the anchor icon.');
    }

    private static function logoUrl(KernelBrowser $client): string
    {
        // The public address of images/logo.svg, which asset() produces too.
        $mapper = $client->getContainer()->get(AssetMapperInterface::class);
        self::assertInstanceOf(AssetMapperInterface::class, $mapper);
        $path = $mapper->getPublicPath('images/logo.svg');
        self::assertNotNull($path, 'The asset mapper does not know images/logo.svg.');

        return $path;
    }
}
