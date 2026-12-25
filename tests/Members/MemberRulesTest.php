<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\Member\MemberType;
use Vereinshafen\Members\MembersModule;

/** The member service refuses what MemberType refuses, with the form's texts, and stores nothing then. */
final class MemberRulesTest extends MembersTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, Closure(MemberInput): void, string, bool}>
     *                                                                                                 what the form gets besides the names, the same change of the service's input, the field, through update
     */
    public static function fixedFields(): iterable
    {
        $long = static fn(int $length): string => str_repeat('a', $length);

        yield 'first name missing' => [['first_name' => ''], static function (MemberInput $input): void {
            $input->firstName = '';
        }, 'first_name', false];
        yield 'last name too long' => [['last_name' => $long(101)], static function (MemberInput $input) use ($long): void {
            $input->lastName = $long(101);
        }, 'last_name', false];
        yield 'nickname too long' => [['nickname' => $long(101)], static function (MemberInput $input) use ($long): void {
            $input->nickname = $long(101);
        }, 'nickname', false];
        yield 'e-mail malformed' => [['email' => 'svea(at)example.org'], static function (MemberInput $input): void {
            $input->email = 'svea(at)example.org';
        }, 'email', false];
        yield 'e-mail too long' => [['email' => $long(180) . '@example.org'], static function (MemberInput $input) use ($long): void {
            $input->email = $long(180) . '@example.org';
        }, 'email', false];
        yield 'street too long' => [['street' => $long(191)], static function (MemberInput $input) use ($long): void {
            $input->street = $long(191);
        }, 'street', false];
        yield 'postal code too long' => [['postal_code' => $long(21)], static function (MemberInput $input) use ($long): void {
            $input->postalCode = $long(21);
        }, 'postal_code', false];
        yield 'city too long' => [['city' => $long(101)], static function (MemberInput $input) use ($long): void {
            $input->city = $long(101);
        }, 'city', false];
        yield 'unknown country' => [['country' => 'XX'], static function (MemberInput $input): void {
            $input->country = 'XX';
        }, 'country', false];
        yield 'leaving date before joining date' => [['periods' => [['joined_on' => '01.03.2020', 'left_on' => '01.01.2020']]], static function (MemberInput $input): void {
            $input->periods = [self::period('2020-03-01', '2020-01-01')];
        }, 'periods', false];
        yield 'two open periods' => [['periods' => [['joined_on' => '01.03.2010', 'left_on' => ''], ['joined_on' => '01.03.2015', 'left_on' => '']]], static function (MemberInput $input): void {
            $input->periods = [self::period('2010-03-01'), self::period('2015-03-01')];
        }, 'periods', false];
        yield 'last name too long through update' => [['last_name' => $long(101)], static function (MemberInput $input) use ($long): void {
            $input->lastName = $long(101);
        }, 'last_name', true];
    }

    /**
     * @param array<string, mixed>       $submitted
     * @param Closure(MemberInput): void $change
     */
    #[Test]
    #[DataProvider('fixedFields')]
    public function SEC_26_RefusedLikeForm(array $submitted, Closure $change, string $field, bool $update): void
    {
        $shown = self::formErrors(MemberType::class, new MemberInput(), [], $submitted + ['first_name' => 'Svea', 'last_name' => 'Ankerberg', 'country' => 'DE'], $field);

        $member = null;
        if ($update) {
            $svea = self::input('Svea', 'Ankerberg');
            $svea->periods = [self::period('2019-03-01')];
            self::storeMember($svea);
            $member = self::stored(Member::class, ['firstName' => 'Svea']);
        }
        $input = $member === null ? self::input('Svea', 'Ankerberg') : MemberInput::of($member);
        $change($input);
        $service = self::service(MemberService::class);
        ActsAs::account(self::getContainer(), 'schreiber', [MembersModule::WRITE]);

        self::assertInputRefused($field, $shown, static fn(): mixed => $member === null ? $service->create($input) : $service->update($member, $input));
    }

    /**
     * @return iterable<string, array{?FieldType, bool, string|bool|DateTimeImmutable|null, ?string, bool}>
     *                                                                                                      the field's type (null: no such field), whether it is required, the value the call sets,
     *                                                                                                      the same value in the form (null: not compared with the form), whether the call leaves the field out
     */
    public static function customValues(): iterable
    {
        yield 'a required field set to blank' => [FieldType::Text, true, '', '', false];
        yield 'a required field left out of the call' => [FieldType::Text, true, null, null, true];
        yield 'text over 1000 characters' => [FieldType::Text, false, str_repeat('a', 1001), str_repeat('a', 1001), false];
        yield 'a number field given "zwölf"' => [FieldType::Number, false, 'zwölf', null, false];
        yield 'a date field given a string' => [FieldType::Date, false, '2024-02-29', null, false];
        yield 'a choice not among the options' => [FieldType::Choice, false, 'XL', null, false];
        yield 'a yes/no field given a string' => [FieldType::Boolean, false, 'ja', null, false];
        yield 'an unknown field id' => [null, false, 'Bootsbauerin', null, false];
    }

    #[Test]
    #[DataProvider('customValues')]
    public function SEC_26_CustomValues(?FieldType $type, bool $required, string|bool|DateTimeImmutable|null $value, ?string $formValue, bool $leftOut): void
    {
        $field = $type === null ? null : self::storeField('feld', 'Feld', $type, $type === FieldType::Choice ? ['S', 'M'] : [], required: $required);
        $fieldId = $field === null ? 1_000_000 : (int) $field->getId();
        $svea = self::input('Svea', 'Ankerberg');
        $svea->periods = [self::period('2019-03-01')];
        self::storeMember($svea);
        $member = self::stored(Member::class, ['firstName' => 'Svea']);
        $input = MemberInput::of($member);
        $service = self::service(MemberService::class);

        $shown = null;
        if ($formValue !== null) {
            $stored = self::stored(Field::class, ['id' => $fieldId]);
            $shown = self::formErrors(
                MemberType::class,
                MemberInput::of($member),
                ['fields' => [$stored]],
                ['first_name' => 'Svea', 'last_name' => 'Ankerberg', 'country' => 'DE', 'custom' => ['f' . $fieldId => $formValue]],
                'custom.f' . $fieldId,
            );
            $member = self::stored(Member::class, ['firstName' => 'Svea']);
            $input = MemberInput::of($member);
        }
        ActsAs::account(self::getContainer(), 'schreiber', [MembersModule::WRITE]);

        if ($leftOut) {
            $input->nickname = 'Ankerchen';
            $service->update($member, $input, []);
            self::assertSame('Ankerchen', self::stored(Member::class, ['firstName' => 'Svea'])->getNickname(), 'The call that leaves the required field out was not served.');
            self::assertSame([], self::storedValues(), 'The field left out got a value.');

            return;
        }

        self::assertInputRefused(
            $type === null ? 'custom' : 'custom.f' . $fieldId,
            $shown,
            static fn(): mixed => $service->update($member, $input, [$fieldId => $value]),
        );
    }
}
