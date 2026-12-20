<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\FieldType;

final class MemberDetailTest extends MembersTestCase
{
    #[Test]
    public function MEM_04_ValuesAreShown(): void
    {
        // Label => type, stored value, shown value.
        $fields = [
            'Beruf' => [FieldType::Text, 'Segelmacher & Taucher', 'Segelmacher & Taucher'],
            'Bootslänge' => [FieldType::Number, '12.5', '12,5'],
            'Schwimmprüfung am' => [FieldType::Date, '2024-02-29', '29.02.2024'],
            'Bootsführerschein' => [FieldType::Boolean, '1', 'Ja'],
            'Vereinsschlüssel' => [FieldType::Boolean, null, 'Nein'],
            'T-Shirt-Größe' => [FieldType::Choice, 'M', 'M'],
        ];
        $values = [];
        $position = 0;
        foreach ($fields as $label => [$type, $stored]) {
            ++$position;
            $field = self::storeField('feld_' . $position, $label, $type, $type === FieldType::Choice ? ['S', 'M'] : [], $position);
            if ($stored !== null) {
                $values[(int) $field->getId()] = $stored;
            }
        }
        $member = self::storeMember(self::input('Svea', 'Ankerberg'), $values);

        $page = $this->client->request('GET', sprintf('/members/%d', $member->getId()));
        self::assertResponseStatusCodeSame(200);
        $text = $page->filter('#content')->text();
        self::assertStringContainsString('Ankerberg', $text);
        foreach ($fields as $label => [, , $shown]) {
            // The value stands right after its label.
            self::assertMatchesRegularExpression(sprintf('/%s:?\s*%s(?![\d,.])/u', preg_quote($label, '/'), preg_quote($shown, '/')), $text);
        }
    }
}
