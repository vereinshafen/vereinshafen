<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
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

    private static function countFields(): int
    {
        return self::service(EntityManagerInterface::class)->getRepository(Field::class)->count();
    }
}
