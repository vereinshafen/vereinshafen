<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberEmailTakenException;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;

final class MemberEmailTest extends MembersTestCase
{
    #[Test]
    #[DataProvider('addresses')]
    public function MEM_15_AddressIsUnique(?string $existing, bool $existingLeft, ?string $entered, bool $editOwn, bool $refused): void
    {
        $other = self::input('Jörg', 'Österle');
        $other->email = $existing;
        $other->periods = $existingLeft ? [self::period('-2 years', '-1 year')] : [];
        $otherId = (int) self::storeMember($other)->getId();

        $service = self::service(MemberService::class);
        $thrown = null;
        try {
            if ($editOwn) {
                $member = self::stored(Member::class, ['id' => $otherId]);
                $input = MemberInput::of($member);
                $input->email = $entered;
                $service->update($member, $input);
            } else {
                $input = self::input('Piet', 'Brandt');
                $input->email = $entered;
                $service->create($input);
            }
        } catch (MemberEmailTakenException $exception) {
            $thrown = $exception;
        }

        if ($refused) {
            self::assertNotNull($thrown, 'The taken address was not refused.');
            self::assertSame([$otherId], self::memberIds());
        } else {
            self::assertNull($thrown, 'An address that is not taken was refused.');
            self::assertCount($editOwn ? 1 : 2, self::memberIds());
        }
    }

    /** @return iterable<string, array{?string, bool, ?string, bool, bool}> existing address, the other has left, entered address, editing the other one itself, refused */
    public static function addresses(): iterable
    {
        yield 'same address' => ['joerg@example.org', false, 'joerg@example.org', false, true];
        yield 'other case and spaces' => ['joerg@example.org', false, '  Joerg@Example.ORG ', false, true];
        yield 'the other one has left' => ['joerg@example.org', true, 'joerg@example.org', false, true];
        yield 'both without address' => [null, false, null, false, false];
        yield 'empty address next to none' => [null, false, '', false, false];
        yield 'other address' => ['joerg@example.org', false, 'piet@example.org', false, false];
        yield 'editing keeps the own address' => ['joerg@example.org', false, 'Joerg@example.org', true, false];
    }

    #[Test]
    public function MEM_15_FormShowsErrorAtField(): void
    {
        $other = self::input('Jörg', 'Österle');
        $other->email = 'joerg@example.org';
        $otherId = (int) self::storeMember($other)->getId();

        $page = $this->save('/members/new', ['first_name' => 'Piet', 'last_name' => 'Brandt', 'email' => 'Joerg@Example.org']);

        self::assertRefusedAt('email', $page);
        $row = $page->filter('[name="email"]')->first()->closest('.mb-3');
        self::assertNotNull($row);
        self::assertStringContainsString('Diese E-Mail-Adresse hat schon ein anderes Mitglied.', $row->filter('.invalid-feedback')->text());
        self::assertSame([$otherId], self::memberIds());
    }

    /** @return list<int> */
    private static function memberIds(): array
    {
        return array_map(intval(...), self::connection()->fetchFirstColumn('SELECT id FROM members__member ORDER BY id'));
    }
}
