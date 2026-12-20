<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberFilter;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\Member\MemberView;

final class MissingRequiredTest extends MembersTestCase
{
    private const string MARK = 'Pflichtwert fehlt';

    /**
     * The fields with the value of the member, null: it has none.
     *
     * @return iterable<string, array{list<array{FieldType, bool, string|null}>, bool, bool}>
     */
    public static function members(): iterable
    {
        yield 'no value row' => [[[FieldType::Text, true, null]], false, true];
        yield 'value there' => [[[FieldType::Text, true, 'Lotse']], false, false];
        yield 'number 0' => [[[FieldType::Number, true, '0']], false, false];
        yield 'yes/no field not ticked' => [[[FieldType::Boolean, true, null]], false, false];
        yield 'field not required' => [[[FieldType::Text, false, null]], false, false];
        yield 'two values missing' => [[[FieldType::Text, true, null], [FieldType::Number, true, null]], false, true];
        yield 'member who left' => [[[FieldType::Text, true, null]], true, true];
    }

    /** @param list<array{FieldType, bool, string|null}> $fields type, required, value */
    #[Test]
    #[DataProvider('members')]
    public function MEM_13_WhoLacksAValue(array $fields, bool $left, bool $lacks): void
    {
        $values = $complete = [];
        foreach ($fields as $index => [$type, $required, $value]) {
            $id = (int) self::storeField('feld_' . $index, 'Feld ' . $index, $type, position: $index, required: $required)->getId();
            $complete[$id] = '1';
            if ($value !== null) {
                $values[$id] = $value;
            }
        }
        $input = self::input('Anna', 'Ankerberg');
        $input->periods = [self::period('-2 years', $left ? '-1 year' : null)];
        self::storeMember($input, $values);
        self::storeMember(self::input('Bert', 'Brandt'), $complete);

        $directory = self::service(MemberDirectory::class);
        $found = $directory->find(new MemberFilter(includeLeft: true, missingRequired: true));
        self::assertSame($lacks ? ['Anna'] : [], array_map(static fn(MemberView $member): string => $member->firstName, $found));
        self::assertSame($lacks ? 1 : 0, $directory->counts()->missingRequired);
    }

    #[Test]
    public function MEM_13_BannerAndMark(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf')->getId();
        self::storeMember(self::input('Svea', 'Ankerberg'), [$job => 'Segelmacherin']);
        self::storeMember(self::input('Piet', 'Brandt'));
        self::storeMember(self::input('Merle', 'Claasen'), [$job => 'Lotsin']);
        $left = self::input('Jonte', 'Dahl');
        $left->periods = [self::period('-3 years', '-1 year')];
        self::storeMember($left);
        $this->save('/members/fields/' . $job, ['required' => true]);
        self::assertResponseRedirects('/members/fields');

        $page = $this->list();
        self::assertRows(['Ankerberg', 'Brandt', 'Claasen', 'Dahl'], $page);
        self::assertSame([false, true, false, true], self::marks($page));
        $banner = $page->filter('#missing-required');
        self::assertCount(1, $banner, 'The list has no banner.');
        self::assertStringContainsString('2 Mitgliedern fehlt ein Pflichtwert', $banner->text());

        $filtered = $this->client->click($banner->selectLink('Anzeigen')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Brandt', 'Dahl'], $filtered);
    }

    #[Test]
    public function MEM_13_NothingMissing(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf', required: true)->getId();
        self::storeMember(self::input('Svea', 'Ankerberg'));
        // Shows that the page would name the missing value.
        $page = $this->list();
        self::assertCount(1, $page->filter('#missing-required'));
        self::assertSame([true], self::marks($page));

        $member = self::stored(Member::class, ['lastName' => 'Ankerberg']);
        self::service(MemberService::class)->update($member, MemberInput::of($member), [$job => 'Segelmacherin']);
        $page = $this->list();
        self::assertCount(0, $page->filter('#missing-required'), 'The banner is there although nobody lacks a value.');
        self::assertSame([false], self::marks($page));
    }

    private function list(): Crawler
    {
        $page = $this->client->request('GET', '/members');
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    /** @return list<bool> whether each row of the list carries the mark */
    private static function marks(Crawler $page): array
    {
        return $page->filter('[data-list-row]')->each(static fn(Crawler $row): bool => str_contains($row->text(), self::MARK));
    }
}
