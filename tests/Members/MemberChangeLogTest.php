<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberChange;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

final class MemberChangeLogTest extends MembersTestCase
{
    /**
     * @param Closure|null      $change called with the test, the member and the ids of statuses, ranks and fields; null: the creation itself; returns what update() returned, null after a request
     * @param list<string>|null $fields the fields of the new entry, null when none is written
     */
    #[Test]
    #[DataProvider('saves')]
    public function MEM_16_SaveIsLogged(?Closure $change, ?array $fields, ?string $author = null): void
    {
        $refs = [
            'aktiv' => (int) self::storeStatus('Aktiv')->getId(),
            'passiv' => (int) self::storeStatus('Passiv', 2)->getId(),
            'steuermann' => (int) self::storeRank('Steuermann')->getId(),
            'jugend' => (int) self::storeRank('Jugend')->getId(),
            'beruf' => (int) self::storeField('beruf', 'Beruf')->getId(),
            'hobby' => (int) self::storeField('hobby', 'Hobby', position: 2)->getId(),
        ];
        $entityManager = self::service(EntityManagerInterface::class);
        $input = self::input('Svea', 'Ankerberg', $entityManager->find(Status::class, $refs['aktiv']), $entityManager->find(Rank::class, $refs['steuermann']));
        $input->street = 'Am Alten Hafen 7';
        $input->email = 'svea.ankerberg@example.org';
        $input->country = null;
        $input->periods = [self::period('2010-03-01', '2015-12-31')];
        $before = new DateTimeImmutable('-1 second');
        $member = self::service(MemberService::class)->create($input, [$refs['beruf'] => 'Segelmacher']);
        $id = (int) $member->getId();

        if ($change === null) {
            $entries = self::entries($id);
            self::assertCount(1, $entries);
            $entry = $entries[0];
        } else {
            $returned = $change($this, self::stored(Member::class, ['id' => $id]), $refs);
            $entries = self::entries($id);
            if ($fields === null) {
                self::assertCount(1, $entries, 'A save without a difference was logged.');
                self::assertSame([], $returned);

                return;
            }
            self::assertCount(2, $entries);
            $entry = $entries[1];
            if ($returned !== null) {
                self::assertIsArray($returned);
                self::assertEqualsCanonicalizing($fields, $returned);
            }
        }
        $after = new DateTimeImmutable('+1 second');

        self::assertSame($id, $entry->getMemberId());
        self::assertEqualsCanonicalizing($fields, $entry->getFields());
        self::assertGreaterThanOrEqual($before->getTimestamp(), $entry->getAt()->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $entry->getAt()->getTimestamp());
        if ($author !== null) {
            self::assertSame($author, $entry->getPrincipalKey());
        }
    }

    /** @return iterable<string, array{Closure|null, list<string>|null, 2?: string}> */
    public static function saves(): iterable
    {
        yield 'creating names the fields with a value' => [
            null,
            ['first_name', 'last_name', 'street', 'email', 'status', 'rank', 'periods', 'custom:Beruf'],
        ];
        yield 'street and a custom field' => [
            static function (self $test, Member $member, array $refs): array {
                $input = MemberInput::of($member);
                $input->street = 'Kaistraße 12';

                return self::service(MemberService::class)->update($member, $input, [$refs['beruf'] => 'Bootsbauerin']);
            },
            ['street', 'custom:Beruf'],
        ];
        yield 'periods' => [
            static function (self $test, Member $member, array $refs): array {
                $input = MemberInput::of($member);
                $input->periods[] = self::period('2018-01-01');

                return self::service(MemberService::class)->update($member, $input);
            },
            ['periods'],
        ];
        yield 'status and rank' => [
            static function (self $test, Member $member, array $refs): array {
                $entityManager = self::service(EntityManagerInterface::class);
                $input = MemberInput::of($member);
                $input->status = $entityManager->find(Status::class, $refs['passiv']);
                $input->rank = $entityManager->find(Rank::class, $refs['jugend']);

                return self::service(MemberService::class)->update($member, $input);
            },
            ['status', 'rank'],
        ];
        yield 'no difference' => [
            static fn(self $test, Member $member, array $refs): array => self::service(MemberService::class)->update($member, MemberInput::of($member), [$refs['beruf'] => 'Segelmacher', $refs['hobby'] => null]),
            null,
        ];
        yield 'the author is the logged-in principal' => [
            static function (self $test, Member $member, array $refs): ?array {
                $container = self::getContainer();
                $editor = new TestPrincipal('member:42');
                AccessFixture::grant($container, AccessFixture::role($container, 'Schriftführung', ['members.read', 'members.write']), $editor->key(), null);
                $test->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
                // The form comes from the administrator; only the saving request is the editor's.
                $form = $test->client->request('GET', sprintf('/members/%d/edit', $member->getId()))->selectButton('Speichern')->form(['city' => 'Wien']);
                $editor->during($test->client, static fn() => $test->client->submit($form));
                self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));

                return null;
            },
            ['city'],
            'member:42',
        ];
    }

    #[Test]
    public function MEM_16_LogShownOnMemberPage(): void
    {
        $beruf = (int) self::storeField('beruf', 'Beruf')->getId();
        $service = self::service(MemberService::class);
        $member = $service->create(self::input('Svea', 'Ankerberg'), [], 'admin');
        $id = (int) $member->getId();
        $input = MemberInput::of($member);
        $input->street = 'Am Alten Hafen 7';
        $service->update($member, $input, [], 'admin');
        $service->update($member, MemberInput::of($member), [$beruf => 'Segelmacher'], 'admin');

        // Three days apart, written in this order.
        $ids = array_map(intval(...), self::connection()->fetchFirstColumn('SELECT id FROM members__change WHERE member_id = ? ORDER BY id', [$id]));
        self::assertCount(3, $ids);
        foreach ($ids as $index => $entry) {
            $at = new DateTimeImmutable(sprintf('2026-03-0%d 10:00:00', $index + 1), new DateTimeZone('UTC'));
            self::connection()->update('members__change', ['at' => $at], ['id' => $entry], ['at' => Types::DATETIME_IMMUTABLE]);
        }
        $admin = self::stored(Admin::class, ['username' => AdminFixture::USERNAME])->displayName();
        $expected = [
            ['03.03.2026', $admin, 'Beruf'],
            ['02.03.2026', $admin, 'Straße'],
            ['01.03.2026', $admin, 'Vorname'],
        ];

        $container = self::getContainer();
        $reader = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), $reader->key(), null);
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $page = null;
        $reader->during($this->client, function () use (&$page, $id): void {
            $page = $this->client->request('GET', sprintf('/members/%d', $id));
        });
        self::assertResponseStatusCodeSame(200);
        self::assertInstanceOf(Crawler::class, $page);
        self::assertLog($expected, $page, 'with "Mitglieder ansehen"');

        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $page = $this->client->request('GET', sprintf('/members/%d', $id));
        self::assertResponseStatusCodeSame(200);
        self::assertLog($expected, $page, 'as the administrator');
    }

    #[Test]
    public function MEM_16_LogDeletedWithMember(): void
    {
        $service = self::service(MemberService::class);
        $svea = $service->create(self::input('Svea', 'Ankerberg'), [], 'admin');
        $piet = $service->create(self::input('Piet', 'Brandt'), [], 'admin');
        $other = (int) $piet->getId();
        $input = MemberInput::of($piet);
        $input->city = 'Kiel';
        $service->update($piet, $input, [], 'admin');
        $expires = new DateTimeImmutable('+1 day', new DateTimeZone('UTC'));
        foreach ([[(int) $svea->getId(), 'svea@example.org'], [$other, 'piet@example.org']] as [$memberId, $email]) {
            self::connection()->insert(
                'members__email_change',
                ['member_id' => $memberId, 'new_email' => $email, 'token_hash' => hash('sha256', $email), 'expires_at' => $expires],
                ['expires_at' => Types::DATETIME_IMMUTABLE]
            );
        }

        $service->delete(self::stored(Member::class, ['firstName' => 'Svea']));

        self::assertSame([$other, $other], array_map(intval(...), self::connection()->fetchFirstColumn('SELECT member_id FROM members__change ORDER BY id')));
        self::assertSame([[$other, 'piet@example.org']], array_map(
            static fn(array $row): array => [(int) $row['member_id'], (string) $row['new_email']],
            self::connection()->fetchAllAssociative('SELECT member_id, new_email FROM members__email_change')
        ));
    }

    /** @return list<MemberChange> the entries of the member, oldest first */
    private static function entries(int $memberId): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $entries = array_values(array_filter(
            $entityManager->getRepository(MemberChange::class)->findAll(),
            static fn(MemberChange $entry): bool => $entry->getMemberId() === $memberId
        ));
        usort($entries, static fn(MemberChange $a, MemberChange $b): int => $a->getAt() <=> $b->getAt());

        return $entries;
    }

    /**
     * The card "Änderungen" has exactly these rows, in this order.
     *
     * @param list<list<string>> $rows texts each row contains
     */
    private static function assertLog(array $rows, Crawler $page, string $viewer): void
    {
        $cards = $page->filter('.card')->reduce(static fn(Crawler $card): bool => $card->filter('h1, h2, h3, h4, h5, .card-title, .card-header')->reduce(
            static fn(Crawler $heading): bool => trim($heading->text()) === 'Änderungen'
        )->count() > 0);
        self::assertCount(1, $cards, sprintf('The member\'s page shows no card "Änderungen" %s.', $viewer));
        $shown = array_values(array_filter($cards->filter('tr')->each(
            static fn(Crawler $row): ?string => $row->filter('td')->count() > 0 ? $row->text() : null
        )));
        self::assertCount(count($rows), $shown, sprintf('The log %s shows: %s', $viewer, implode(' | ', $shown)));
        foreach ($rows as $index => $texts) {
            foreach ($texts as $text) {
                self::assertStringContainsString($text, $shown[$index], sprintf('The log %s shows: %s', $viewer, implode(' | ', $shown)));
            }
        }
    }
}
