<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\GermanTexts;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

final class MembersTextsTest extends MembersTestCase
{
    use GermanTexts;

    #[Test]
    #[DataProvider('pages')]
    public function UI_01_PagesUseTheGermanCatalogue(string $path): void
    {
        $status = self::storeStatus('Aktiv');
        $rank = self::storeRank('Steuermann');
        $field = self::storeField('beruf', 'Beruf');
        $member = self::storeMember(self::input('Svea', 'Ankerberg', $status, $rank), [(int) $field->getId() => 'Segelmacherin']);

        $this->client->enableProfiler();
        $this->client->request('GET', strtr($path, [
            '{status}' => (string) $status->getId(),
            '{rank}' => (string) $rank->getId(),
            '{field}' => (string) $field->getId(),
            '{member}' => (string) $member->getId(),
        ]));
        self::assertResponseStatusCodeSame(200);
        self::assertTextsAreGerman($this->client, 'members');
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'member list' => ['/members'];
        yield 'member' => ['/members/{member}'];
        yield 'new member' => ['/members/new'];
        yield 'edit member' => ['/members/{member}/edit'];
        yield 'statuses' => ['/members/statuses'];
        yield 'new status' => ['/members/statuses/new'];
        yield 'edit status' => ['/members/statuses/{status}'];
        yield 'ranks' => ['/members/ranks'];
        yield 'new rank' => ['/members/ranks/new'];
        yield 'edit rank' => ['/members/ranks/{rank}'];
        yield 'fields' => ['/members/fields'];
        yield 'new field' => ['/members/fields/new'];
        yield 'edit field' => ['/members/fields/{field}'];
    }
}
