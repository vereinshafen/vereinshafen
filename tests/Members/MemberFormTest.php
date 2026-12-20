<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;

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
        'joined_on' => '01.03.2019',
        'left_on' => '31.12.2025',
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
        $changes = ['last_name' => 'Brandt', 'nickname' => '', 'email' => 'svea.brandt@example.org', 'city' => 'Graz', 'joined_on' => '29.02.2020', 'left_on' => ''];
        $this->save(sprintf('/members/%d/edit', $member->getId()), $changes);
        self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));
        $changed = self::stored(Member::class, []);
        self::assertSame($member->getId(), $changed->getId());
        self::assertSame(array_replace(self::DETAILS, $changes, ['nickname' => null, 'left_on' => null]), self::details($changed));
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
        yield 'impossible date' => [['joined_on' => '31.02.2026', 'left_on' => ''], 'joined_on'];
        yield 'two-digit year' => [['joined_on' => '01.03.19'], 'joined_on'];
        yield 'leaving before joining' => [['left_on' => '28.02.2019'], 'left_on'];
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

    /** @return array<string, string|null> the stored values, by the name of their form field and as it shows them */
    private static function details(Member $member): array
    {
        return [
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'nickname' => $member->getNickname(),
            'email' => $member->getEmail(),
            'street' => $member->getStreet(),
            'postal_code' => $member->getPostalCode(),
            'city' => $member->getCity(),
            'country' => $member->getCountry(),
            'joined_on' => $member->getJoinedOn()?->format('d.m.Y'),
            'left_on' => $member->getLeftOn()?->format('d.m.Y'),
        ];
    }
}
