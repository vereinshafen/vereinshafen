<?php

namespace Vereinshafen\Core\Tests\Members;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberDeleted;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;

final class MemberServiceTest extends MembersTestCase
{
    #[Test]
    public function MEM_04_ValuesAreKept(): void
    {
        $values = [
            'beruf' => [FieldType::Text, 'Bootsbauer & Segelmacher, "Große Werft"'],
            'nummer' => [FieldType::Number, '123456789012345.123456'],
            'pruefung' => [FieldType::Date, new DateTimeImmutable('2024-02-29')],
            'schein' => [FieldType::Boolean, true],
            'groesse' => [FieldType::Choice, 'M'],
        ];
        $custom = [];
        /** @var array<string, int> $ids */
        $ids = [];
        foreach ($values as $key => [$type, $value]) {
            $ids[$key] = (int) self::storeField($key, ucfirst($key), $type, $type === FieldType::Choice ? ['S', 'M'] : [])->getId();
            $custom[$ids[$key]] = $value;
        }

        self::service(MemberService::class)->create(self::input('Svea', 'Ankerberg'), $custom);
        foreach ($values as $key => [$type, $value]) {
            $member = self::stored(Member::class, ['firstName' => 'Svea']);
            $read = $member->value(self::field($key));
            self::assertSame($type, $read->type);
            if ($value instanceof DateTimeImmutable) {
                self::assertInstanceOf(DateTimeImmutable::class, $read->value);
                self::assertSame('2024-02-29', $read->value->format('Y-m-d'));
            } else {
                self::assertSame($value, $read->value);
            }
        }

        // Two are emptied, the other three are not named.
        $member = self::stored(Member::class, ['firstName' => 'Svea']);
        self::service(MemberService::class)->update($member, MemberInput::of($member), [$ids['nummer'] => null, $ids['schein'] => false]);
        self::assertSame(
            [$member->getId() => [$ids['beruf'] => $values['beruf'][1], $ids['pruefung'] => '2024-02-29', $ids['groesse'] => 'M']],
            self::storedValues()
        );
    }

    #[Test]
    public function MEM_07_DeletingRemovesThePersonalData(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf')->getId();
        $hobby = (int) self::storeField('hobby', 'Hobby')->getId();
        $svea = self::input('Svea', 'Ankerberg');
        $svea->periods = [self::period('2010-03-01', '2015-12-31'), self::period('2018-01-01')];
        $id = (int) self::storeMember($svea, [$job => 'Bootsbauerin', $hobby => 'Angeln'])->getId();
        $piet = self::input('Piet', 'Brandt');
        $piet->periods = [self::period('2012-01-01', '2016-06-30'), self::period('2020-02-01')];
        $other = (int) self::storeMember($piet, [$job => 'Lotse'])->getId();

        $events = [];
        self::service(EventDispatcherInterface::class)->addListener(MemberDeleted::class, static function (MemberDeleted $event) use (&$events): void {
            $events[] = [$event->id, self::memberIds()];
        });
        self::service(MemberService::class)->delete(self::stored(Member::class, ['firstName' => 'Svea']));

        // One event, with the id of the member, when it is already gone.
        self::assertSame([[$id, [$other]]], $events);
        self::assertSame([$other => [$job => 'Lotse']], self::storedValues());
        self::assertSame([$other, $other], array_map(intval(...), self::connection()->fetchFirstColumn('SELECT member_id FROM members__period')));
    }

    /** The field as the member loaded last knows it. */
    private static function field(string $key): Field
    {
        $field = self::service(EntityManagerInterface::class)->getRepository(Field::class)->findOneBy(['key' => $key]);
        self::assertInstanceOf(Field::class, $field);

        return $field;
    }

    /** @return list<int> */
    private static function memberIds(): array
    {
        return array_map(intval(...), self::connection()->fetchFirstColumn('SELECT id FROM members__member ORDER BY id'));
    }
}
