<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\BackLinks;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

final class BackLinkPagesTest extends MembersTestCase
{
    use BackLinks;

    /**
     * @return iterable<string, array{Closure(): array{string, string}, string, bool}>
     *                                                                                 the page and the address the back link leads to; the name of the link ('': the title of the member page it leads to); whether the page is a form with an "Abbrechen" link to the same address
     */
    public static function pages(): iterable
    {
        $member = static fn(): int => (int) self::storeMember(self::input('Svea', 'Ankerberg'))->getId();

        yield 'member detail > Mitglieder' => [static fn(): array => [sprintf('/members/%d', $member()), '/members'], 'Mitglieder', false];
        yield 'new member > Mitglieder' => [static fn(): array => ['/members/new', '/members'], 'Mitglieder', true];
        yield 'edit member > the member' => [static function () use ($member): array {
            $id = $member();

            return [sprintf('/members/%d/edit', $id), sprintf('/members/%d', $id)];
        }, '', true];
        yield 'new status > Status' => [static fn(): array => ['/members/statuses/new', '/members/statuses'], 'Status', true];
        yield 'new rank > Ränge' => [static fn(): array => ['/members/ranks/new', '/members/ranks'], 'Ränge', true];
        yield 'new field > Felder' => [static fn(): array => ['/members/fields/new', '/members/fields'], 'Felder', true];
    }

    /** @param Closure(): array{string, string} $paths */
    #[Test]
    #[DataProvider('pages')]
    public function UI_10_MembersPagesLinkBack(Closure $paths, string $label, bool $form): void
    {
        [$path, $back] = $paths();
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);

        if ($label === '') {
            $link = $page->filter('.page-header .page-pretitle a');
            self::assertCount(1, $link, 'The page header does not show exactly one back link above the title.');
            $label = trim((string) preg_replace('/\s+/u', ' ', $link->text()));
            self::assertStringContainsString('Ankerberg', $label, 'The back link is not named after the member.');
            self::assertStringContainsString($label, $this->client->request('GET', $back)->filter('h1')->first()->text(), 'The back link is not named as the member page is titled.');
        }
        self::assertBackLink($page, $back, $label);
        if ($form) {
            self::assertCancelLeadsTo($page, $back);
        }
    }
}
