<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldService;
use Vereinshafen\Members\Field\FieldType;

final class FieldPagesTest extends MembersTestCase
{
    #[Test]
    public function MEM_04_FieldsAreDefined(): void
    {
        // One of each type; a line break of a form is CR LF.
        $fields = [
            'Beruf' => ['text', '', []],
            'Bootslänge' => ['number', '', []],
            'Schwimmprüfung am' => ['date', '', []],
            'Bootsführerschein' => ['boolean', '', []],
            'T-Shirt-Größe' => ['choice', "S\r\n M \r\n\r\nL", ['S', 'M', 'L']],
        ];
        $position = 0;
        foreach ($fields as $label => [$type, $options, $stored]) {
            $this->save('/members/fields/new', ['label' => $label, 'type' => $type, 'options' => $options, 'position' => (string) ++$position, 'in_list' => true]);
            self::assertResponseRedirects('/members/fields');
            $field = self::stored(Field::class, ['label' => $label]);
            self::assertSame([FieldType::from($type), $stored, $position, true], [$field->getType(), $field->getOptions(), $field->getPosition(), $field->isInList()]);
        }
        self::assertRows(array_keys($fields), $this->client->request('GET', '/members/fields'));

        self::assertRefusedAt('options', $this->save('/members/fields/new', ['label' => 'Liegeplatz', 'type' => 'choice', 'options' => " \r\n", 'position' => '6', 'in_list' => true]));
        self::assertSame(5, self::countFields());

        // Label, position and "in the list" change; the type is fixed, also for a request that names another.
        $field = self::stored(Field::class, ['label' => 'T-Shirt-Größe']);
        self::assertSame('t_shirt_groesse', $field->getKey());
        $path = sprintf('/members/fields/%d', $field->getId());
        $page = $this->client->request('GET', $path);
        self::assertCount(1, $page->filter('[name="type"][disabled], fieldset[disabled] [name="type"]'), 'The type can be changed.');
        $form = $page->selectButton('Speichern')->form(['label' => 'Pullovergröße', 'position' => '0', 'in_list' => false]);
        $this->client->request($form->getMethod(), $form->getUri(), ['type' => 'text'] + $form->getPhpValues());
        self::assertResponseRedirects('/members/fields');
        $changed = self::stored(Field::class, ['label' => 'Pullovergröße']);
        self::assertSame(
            [$field->getId(), 't_shirt_groesse', FieldType::Choice, ['S', 'M', 'L'], 0, false],
            [$changed->getId(), $changed->getKey(), $changed->getType(), $changed->getOptions(), $changed->getPosition(), $changed->isInList()]
        );

        // Four are in the list now; the 20th still fits.
        for ($number = 5; $number < FieldService::MAX_LISTED; ++$number) {
            self::storeField('merkmal_' . $number, 'Merkmal ' . $number, position: $number);
        }
        $last = ['label' => 'Patenschaft', 'type' => 'text', 'position' => '30', 'in_list' => true];
        $this->save('/members/fields/new', $last);
        self::assertResponseRedirects('/members/fields');
        self::assertRefusedAt('in_list', $this->save('/members/fields/new', ['label' => 'Lieblingshafen'] + $last));
        self::assertSame(21, self::countFields());
    }

    #[Test]
    public function MEM_04_ValuesInUse(): void
    {
        $size = self::storeField('groesse', 'Größe', FieldType::Choice, ['S', 'M', 'L']);
        $job = self::storeField('beruf', 'Beruf', position: 2);
        $sizeId = (int) $size->getId();
        $jobId = (int) $job->getId();
        $members = [];
        foreach (['Svea' => 'M', 'Jonte' => 'M', 'Merle' => 'M', 'Piet' => 'S'] as $firstName => $value) {
            $members[] = (int) self::storeMember(self::input($firstName, 'Ankerberg'), [$sizeId => $value, $jobId => 'Segelmacher'])->getId();
        }
        $path = sprintf('/members/fields/%d', $sizeId);

        // Three members have M, nobody has L.
        $page = $this->save($path, ['options' => "S\r\nL"]);
        self::assertResponseStatusCodeSame(422);
        self::assertErrorNames(3, $page);
        self::assertSame(['S', 'M', 'L'], self::stored(Field::class, ['key' => 'groesse'])->getOptions());
        $this->save($path, ['options' => "S\r\nM"]);
        self::assertResponseRedirects('/members/fields');
        self::assertSame(['S', 'M'], self::stored(Field::class, ['key' => 'groesse'])->getOptions());

        $page = $this->delete($path, 'Feld löschen');
        self::assertRouteSame('members_field_index');
        self::assertRows(['Beruf'], $page);
        self::assertSame(array_fill_keys($members, [$jobId => 'Segelmacher']), self::storedValues());
    }

    #[Test]
    public function MEM_11_RequiredIsSet(): void
    {
        // Label => type, "Pflichtfeld" when created, when changed, and as stored after each.
        $fields = [
            'Beruf' => ['text', true, false, [true, false]],
            'Bootslänge' => ['number', false, true, [false, true]],
            'Bootsführerschein' => ['boolean', true, true, [false, false]],
        ];
        $position = 0;
        foreach ($fields as $label => [$type, $created]) {
            $this->save('/members/fields/new', ['label' => $label, 'type' => $type, 'position' => (string) ++$position, 'required' => $created]);
            self::assertResponseRedirects('/members/fields');
        }
        $this->assertRequired(array_map(static fn(array $field): bool => $field[3][0], $fields));

        foreach ($fields as $label => [, , $changed]) {
            $this->save(sprintf('/members/fields/%d', self::stored(Field::class, ['label' => $label])->getId()), ['required' => $changed]);
            self::assertResponseRedirects('/members/fields');
        }
        $this->assertRequired(array_map(static fn(array $field): bool => $field[3][1], $fields));
    }

    #[Test]
    public function SELF_01_FieldMarkedMemberEditable(): void
    {
        $name = self::markName($this->client->request('GET', '/members/fields/new'), false);

        // Label => marked when created, then when changed.
        $fields = ['Beruf' => [true, false], 'Hobby' => [null, true]];
        $position = 0;
        foreach ($fields as $label => [$created]) {
            $values = ['label' => $label, 'type' => 'text', 'position' => (string) ++$position];
            $this->save('/members/fields/new', $created === null ? $values : [$name => $created] + $values);
            self::assertResponseRedirects('/members/fields');
            $field = self::stored(Field::class, ['label' => $label]);
            self::assertSame($created ?? false, $field->isMemberEditable(), $label);
            self::markName($this->client->request('GET', sprintf('/members/fields/%d', $field->getId())), $created ?? false);
        }

        foreach ($fields as $label => [, $changed]) {
            $path = sprintf('/members/fields/%d', self::stored(Field::class, ['label' => $label])->getId());
            $this->save($path, [$name => $changed]);
            self::assertResponseRedirects('/members/fields');
            self::assertSame($changed, self::stored(Field::class, ['label' => $label])->isMemberEditable(), $label);
            self::markName($this->client->request('GET', $path), $changed);
        }
    }

    /** The name of the checkbox "Mitglied darf ändern" in the field form, which is ticked or not. */
    private static function markName(Crawler $page, bool $ticked): string
    {
        self::assertResponseStatusCodeSame(200);
        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => trim($label->text()) === 'Mitglied darf ändern');
        self::assertCount(1, $labels, 'The field form has no field "Mitglied darf ändern".');
        $box = $page->filter(sprintf('input[type="checkbox"]#%s', $labels->attr('for')));
        self::assertCount(1, $box, 'The label "Mitglied darf ändern" belongs to no checkbox.');
        self::assertSame($ticked, $box->attr('checked') !== null, 'The mark is shown wrongly.');

        return (string) $box->attr('name');
    }

    /** @param array<string, bool> $required label => whether the field is stored and listed as required, in the order of the list */
    private function assertRequired(array $required): void
    {
        $page = $this->client->request('GET', '/members/fields');
        self::assertRows(array_keys($required), $page);
        $cells = $page->filter('[data-list-row] td[data-label="Pflichtfeld"]')->each(static fn(Crawler $cell): string => $cell->text());
        self::assertSame(array_map(static fn(bool $is): string => $is ? 'Ja' : 'Nein', array_values($required)), $cells);
        foreach ($required as $label => $is) {
            self::assertSame($is, self::stored(Field::class, ['label' => $label])->isRequired(), $label);
        }
    }

    private static function countFields(): int
    {
        return self::service(EntityManagerInterface::class)->getRepository(Field::class)->count();
    }
}
