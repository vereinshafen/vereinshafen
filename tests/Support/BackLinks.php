<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\DomCrawler\Crawler;

/** Checks of the link back above the title of a page (UI-10) and of the way to cancel a form. */
trait BackLinks
{
    /** The page header shows above its title one link with an arrow, named $label, to $href. */
    protected static function assertBackLink(Crawler $page, string $href, string $label): void
    {
        $link = self::backLinks($page);
        self::assertCount(1, $link, 'The page header does not show exactly one back link above the title.');
        self::assertSame($href, $link->attr('href'), 'The back link leads elsewhere.');
        self::assertSame($label, trim((string) preg_replace('/\s+/u', ' ', $link->text())), 'The back link is not named after its page.');
        self::assertGreaterThan(0, $link->filter('svg')->count(), 'The back link shows no arrow.');

        $header = $link->closest('.page-header');
        self::assertNotNull($header, 'The back link stands outside the page header.');
        $html = $header->html();
        $title = strpos($html, '<h1');
        self::assertNotFalse($title, 'The page header has no title.');
        self::assertLessThan($title, strpos($html, 'page-pretitle'), 'The back link does not stand above the title.');
    }

    /** The page header shows no back link. */
    protected static function assertNoBackLink(Crawler $page): void
    {
        self::assertCount(0, self::backLinks($page), 'The page header shows a back link.');
    }

    /** The form still offers "Abbrechen", leading to $href. */
    protected static function assertCancelLeadsTo(Crawler $page, string $href): void
    {
        $cancel = $page->filter('.page-body a')->reduce(
            static fn(Crawler $link): bool => trim($link->text()) === 'Abbrechen'
        );
        self::assertGreaterThan(0, $cancel->count(), 'The form offers no "Abbrechen".');
        self::assertSame($href, $cancel->first()->attr('href'), '"Abbrechen" leads elsewhere.');
    }

    private static function backLinks(Crawler $page): Crawler
    {
        return $page->filter('.page-header .page-pretitle a');
    }
}
