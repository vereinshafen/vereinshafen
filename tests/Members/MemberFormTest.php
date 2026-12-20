<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\Period;

final class MemberFormTest extends MembersTestCase
{
    private const array DETAILS = [
        'first_name' => 'Svea',
        'last_name' => 'Ankerberg',
        'nickname' => 'Ankerchen',
        'email' => 'svea.ankerberg@example.org',
        'street' => 'Am Alten Hafen 7',
        'postal_code' => '1010',
        'city' => 'Wien',
        'country' => 'AT',
        'periods[0][joined_on]' => '01.03.2019',
        'periods[0][left_on]' => '31.12.2025',
    ];

    #[Test]
    public function MEM_01_CreatesAndEdits(): void
    {
        $status = self::storeStatus('Aktiv');
        $rank = self::storeRank('Steuermann');
        $this->save('/members/new', ['status' => (string) $status->getId(), 'rank' => (string) $rank->getId()] + self::DETAILS);
        $member = self::stored(Member::class, []);
        self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));
        self::assertSame(self::DETAILS, self::details($member));
        self::assertSame([$status->getId(), $rank->getId()], [$member->getStatus()?->getId(), $member->getRank()?->getId()]);

        // The form shows the stored values, so those not touched stay.
        $changes = ['last_name' => 'Brandt', 'nickname' => '', 'email' => 'svea.brandt@example.org', 'city' => 'Graz', 'periods[0][joined_on]' => '29.02.2020', 'periods[0][left_on]' => ''];
        $this->save(sprintf('/members/%d/edit', $member->getId()), $changes);
        self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));
        $changed = self::stored(Member::class, []);
        self::assertSame($member->getId(), $changed->getId());
        self::assertSame(array_replace(self::DETAILS, $changes, ['nickname' => null, 'periods[0][left_on]' => null]), self::details($changed));
    }

    /** @param array<string, string> $wrong */
    #[Test]
    #[DataProvider('wrongInput')]
    public function MEM_01_WrongInputIsRefused(array $wrong, string $field): void
    {
        self::assertRefusedAt($field, $this->save('/members/new', $wrong + self::DETAILS));
        self::assertSame(0, self::service(EntityManagerInterface::class)->getRepository(Member::class)->count());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function wrongInput(): iterable
    {
        yield 'no last name' => [['last_name' => ''], 'last_name'];
        yield 'invalid e-mail address' => [['email' => 'svea.ankerberg'], 'email'];
        yield 'impossible date' => [['periods[0][joined_on]' => '31.02.2026', 'periods[0][left_on]' => ''], 'periods[0][joined_on]'];
        yield 'two-digit year' => [['periods[0][joined_on]' => '01.03.19'], 'periods[0][joined_on]'];
        yield 'leaving before joining' => [['periods[0][left_on]' => '28.02.2019'], 'periods[0][left_on]'];
    }

    #[Test]
    public function MEM_04_FieldsInTheForm(): void
    {
        $job = self::storeField('beruf', 'Beruf')->getId();
        $length = self::storeField('laenge', 'Bootslänge', FieldType::Number, position: 2)->getId();
        $test = self::storeField('pruefung', 'Schwimmprüfung am', FieldType::Date, position: 3)->getId();
        $licence = self::storeField('schein', 'Bootsführerschein', FieldType::Boolean, position: 4)->getId();
        $size = self::storeField('groesse', 'Größe', FieldType::Choice, ['S', 'M'], 5)->getId();
        $entered = [
            "custom[f$job]" => 'Segelmacher & Taucher',
            "custom[f$length]" => '12,5',
            "custom[f$test]" => '29.02.2024',
            "custom[f$size]" => 'M',
        ];

        $this->save('/members/new', ['first_name' => 'Svea', 'last_name' => 'Ankerberg', "custom[f$licence]" => true] + $entered);
        $id = (int) self::stored(Member::class, [])->getId();
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        $stored = [$id => [$job => 'Segelmacher & Taucher', $length => '12.5', $test => '2024-02-29', $licence => '1', $size => 'M']];
        self::assertSame($stored, self::storedValues());

        $path = sprintf('/members/%d/edit', $id);
        $form = $this->client->request('GET', $path)->selectButton('Speichern')->form();
        $shown = $form->getValues();
        foreach ($entered as $name => $value) {
            self::assertSame($value, $shown[$name] ?? null, sprintf('The form does not show "%s" again.', $name));
        }
        $checkbox = $form->get("custom[f$licence]");
        self::assertInstanceOf(ChoiceFormField::class, $checkbox);
        self::assertTrue($checkbox->hasValue(), 'The yes/no field is not ticked.');

        self::assertRefusedAt("custom[f$length]", $this->save($path, ["custom[f$length]" => 'zwölf']));
        self::assertRefusedAt("custom[f$test]", $this->save($path, ["custom[f$test]" => '31.02.2024']));
        self::assertSame($stored, self::storedValues());
    }

    #[Test]
    public function MEM_09_JoinsAgain(): void
    {
        $id = self::storeWhoLeft();
        $path = sprintf('/members/%d/edit', $id);
        $shown = $this->client->request('GET', $path)->selectButton('Speichern')->form()->getValues();
        $rows = array_filter($shown, static fn(string $name): bool => str_starts_with($name, 'periods['), ARRAY_FILTER_USE_KEY);
        self::assertSame([
            'periods[0][joined_on]' => '01.03.2010',
            'periods[0][left_on]' => '31.12.2015',
            'periods[1][joined_on]' => '',
            'periods[1][left_on]' => '',
        ], $rows);

        $this->save($path, ['periods[1][joined_on]' => '01.01.2018']);
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        self::assertSame(['01.03.2010–31.12.2015', '01.01.2018–'], self::storedPeriods($id));
        $periods = LoginForm::followRedirects($this->client)->filter('[data-period]');
        self::assertCount(2, $periods);
        self::assertStringContainsString('01.01.2018', $periods->eq(0)->text());
        self::assertStringContainsString('01.03.2010', $periods->eq(1)->text());
        self::assertStringContainsString('31.12.2015', $periods->eq(1)->text());

        $this->save($path, ['periods[0][joined_on]' => '', 'periods[0][left_on]' => '']);
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        self::assertSame(['01.01.2018–'], self::storedPeriods($id));
    }

    /** @param array<string, string> $entered */
    #[Test]
    #[DataProvider('unfitPeriods')]
    public function MEM_09_PeriodsThatDoNotFitAreRefused(array $entered, string $field): void
    {
        $id = self::storeWhoLeft();

        $page = $this->save(sprintf('/members/%d/edit', $id), ['last_name' => 'Brandt'] + $entered);
        self::assertRefusedAt($field, $page);
        self::assertSame('Ankerberg', self::stored(Member::class, ['id' => $id])->getLastName());
        self::assertSame(['01.03.2010–31.12.2015'], self::storedPeriods($id));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function unfitPeriods(): iterable
    {
        yield 'leaving date alone' => [['periods[1][left_on]' => '31.12.2020'], 'periods[1][joined_on]'];
        yield 'joining on the last leaving date' => [['periods[1][joined_on]' => '31.12.2015'], 'periods[1][joined_on]'];
        yield 'earlier period still open' => [['periods[0][left_on]' => '', 'periods[1][joined_on]' => '01.01.2018'], 'periods[0][left_on]'];
    }

    /** @param list<string> $options */
    #[Test]
    #[DataProvider('requiredFields')]
    public function MEM_11_RequiredFieldStopsTheForm(FieldType $type, array $options, string $empty, string $value, string $stored): void
    {
        // The member is there before the field.
        $id = (int) self::storeMember(self::input('Svea', 'Ankerberg'))->getId();
        $fieldId = (int) self::storeField('angabe', 'Angabe', $type, $options, required: true)->getId();
        $field = "custom[f$fieldId]";
        $path = sprintf('/members/%d/edit', $id);

        self::assertRefusedAt($field, $this->save('/members/new', ['first_name' => 'Piet', 'last_name' => 'Brandt', $field => $empty]));
        self::assertRefusedAt($field, $this->save($path, ['last_name' => 'Claasen', $field => $empty]));
        self::assertSame('Ankerberg', self::stored(Member::class, [])->getLastName());

        $this->save($path, [$field => $value]);
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        self::assertSame([$id => [$fieldId => $stored]], self::storedValues());
    }

    /** @return iterable<string, array{FieldType, list<string>, string, string, string}> */
    public static function requiredFields(): iterable
    {
        yield 'text of blanks' => [FieldType::Text, [], '   ', 'Lotse', 'Lotse'];
        yield 'number' => [FieldType::Number, [], '', '0', '0'];
        yield 'date' => [FieldType::Date, [], '', '29.02.2024', '2024-02-29'];
        yield 'choice' => [FieldType::Choice, ['S', 'M'], '', 'M', 'M'];
    }

    /**
     * @param array<string, string> $entered
     * @param list<string>          $hints   the texts, without case
     */
    #[Test]
    #[DataProvider('equalMembers')]
    public function MEM_10_HintAtEqualNameOrAddress(array $entered, bool $otherLeft, bool $edit, array $hints): void
    {
        $other = self::input('Jörg', 'Österle');
        $other->email = 'joerg@example.org';
        $other->periods = $otherLeft ? [self::period('-2 years', '-1 year')] : [];
        self::storeMember($other);
        $path = $edit ? sprintf('/members/%d/edit', self::storeMember(self::input('Merle', 'Claasen'))->getId()) : '/members/new';

        $this->save($path, ['nickname' => 'Seebär'] + $entered);
        $saved = self::stored(Member::class, ['nickname' => 'Seebär']);
        self::assertSame(array_values($entered), [$saved->getFirstName(), $saved->getLastName(), $saved->getEmail()]);
        self::assertResponseRedirects(sprintf('/members/%d', $saved->getId()));
        $warnings = LoginForm::followRedirects($this->client)->filter('.alert-warning')->each(static fn(Crawler $alert): string => mb_strtolower($alert->text()));
        self::assertCount(count($hints), $warnings, implode(' | ', $warnings));
        foreach ($hints as $hint) {
            self::assertStringContainsString(mb_strtolower($hint), implode(' | ', $warnings));
        }
    }

    /** @return iterable<string, array{array<string, string>, bool, bool, list<string>}> */
    public static function equalMembers(): iterable
    {
        $name = 'Ein anderes Mitglied heißt auch Jörg Österle.';
        $address = 'Dieselbe E-Mail-Adresse hat auch: Jörg Österle';
        $sameName = ['first_name' => 'JÖRG', 'last_name' => 'österle', 'email' => 'anderer@example.org'];
        $sameAddress = ['first_name' => 'Piet', 'last_name' => 'Brandt', 'email' => 'Joerg@Example.org'];
        yield 'same name in other case' => [$sameName, false, false, [$name]];
        yield 'same address in other case' => [$sameAddress, false, false, [$address]];
        yield 'the other one has left' => [array_replace($sameName, ['email' => 'joerg@example.org']), true, false, [$name, $address]];
        yield 'editing' => [array_replace($sameName, ['email' => 'joerg@example.org']), false, true, [$name, $address]];
        yield 'only the last name equal' => [array_replace($sameName, ['first_name' => 'Piet']), false, false, []];
    }

    /** @return array<string, string|null> the stored values, by the name of their form field and as it shows them */
    private static function details(Member $member): array
    {
        $details = [
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'nickname' => $member->getNickname(),
            'email' => $member->getEmail(),
            'street' => $member->getStreet(),
            'postal_code' => $member->getPostalCode(),
            'city' => $member->getCity(),
            'country' => $member->getCountry(),
        ];
        foreach ($member->getPeriods() as $row => $period) {
            $details["periods[$row][joined_on]"] = $period->getJoinedOn()->format('d.m.Y');
            $details["periods[$row][left_on]"] = $period->getLeftOn()?->format('d.m.Y');
        }

        return $details;
    }

    /** A member who was in the club once. */
    private static function storeWhoLeft(): int
    {
        $input = self::input('Svea', 'Ankerberg');
        $input->periods = [self::period('2010-03-01', '2015-12-31')];

        return (int) self::storeMember($input)->getId();
    }

    /** @return list<string> e.g. "01.03.2010–31.12.2015" or "01.03.2010–" */
    private static function storedPeriods(int $id): array
    {
        return array_map(
            static fn(Period $period): string => $period->getJoinedOn()->format('d.m.Y') . '–' . $period->getLeftOn()?->format('d.m.Y'),
            self::stored(Member::class, ['id' => $id])->getPeriods()
        );
    }
}
