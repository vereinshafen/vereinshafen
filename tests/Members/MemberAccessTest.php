<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Members\Member\Member;

final class MemberAccessTest extends MembersTestCase
{
    /** @param list<string> $paths */
    #[Test]
    #[DataProvider('pages')]
    public function MEM_01_RightsAreChecked(array $paths, bool $forReaders): void
    {
        $ids = [
            '{status}' => (string) self::storeStatus('Aktiv')->getId(),
            '{rank}' => (string) self::storeRank('Steuermann')->getId(),
            '{field}' => (string) self::storeField('beruf', 'Beruf')->getId(),
            '{member}' => (string) self::storeMember(self::input('Svea', 'Ankerberg'))->getId(),
        ];
        $container = self::getContainer();
        $reader = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), $reader->key(), null);

        foreach ($paths as $path) {
            $path = strtr($path, $ids);
            $this->openAs(new TestPrincipal('member:1'), $path);
            self::assertResponseStatusCodeSame(403, sprintf('%s without a right', $path));
            $this->openAs($reader, $path);
            self::assertResponseStatusCodeSame($forReaders ? 200 : 403, sprintf('%s with "members.read"', $path));
        }
        self::stored(Member::class, ['firstName' => 'Svea']);
    }

    /** @return iterable<string, array{list<string>, bool}> */
    public static function pages(): iterable
    {
        yield 'list' => [['/members'], true];
        yield 'member' => [['/members/{member}'], true];
        yield 'export' => [['/system/lists/members.members/export'], true];
        yield 'form' => [['/members/new', '/members/{member}/edit'], false];
        yield 'deletion' => [['/members/{member}/delete'], false];
        yield 'statuses' => [['/members/statuses', '/members/statuses/new', '/members/statuses/{status}'], false];
        yield 'ranks' => [['/members/ranks', '/members/ranks/new', '/members/ranks/{rank}'], false];
        yield 'fields' => [['/members/fields', '/members/fields/new', '/members/fields/{field}'], false];
    }

    /** Opens the page with this account, a deletion with the valid form of the administrator. */
    private function openAs(TestPrincipal $principal, string $path): void
    {
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $deletion = null;
        if (str_ends_with($path, '/delete')) {
            $deletion = $this->client->request('GET', substr($path, 0, -strlen('delete')) . 'edit')
                ->filter('form[action$="/delete"]')->selectButton('Mitglied löschen')->form();
        }

        $principal->during($this->client, fn() => $deletion === null ? $this->client->request('GET', $path) : $this->client->submit($deletion));
    }
}
