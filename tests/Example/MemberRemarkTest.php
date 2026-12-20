<?php

namespace Vereinshafen\Core\Tests\Example;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Field\FormField;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberService;

final class MemberRemarkTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return ['members', 'example'];
    }

    #[Test]
    public function MOD_06_FieldInTheMemberForm(): void
    {
        $field = $this->remarkField('/members/new');
        self::assertSame('Bemerkung', trim($field->getLabel()->textContent ?? ''));
        self::assertSame('', $field->getValue());

        self::assertRefusedAt('last_name', $this->save('/members/new', ['first_name' => 'Svea', 'last_name' => '', 'example_remark' => 'Hat den Schlüssel']));
        self::assertSame([], self::remarks());

        $this->save('/members/new', ['first_name' => 'Svea', 'last_name' => 'Ankerberg', 'example_remark' => 'Hat den Schlüssel']);
        $id = (int) self::stored(Member::class, [])->getId();
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        self::assertSame([$id => 'Hat den Schlüssel'], self::remarks());

        $path = sprintf('/members/%d/edit', $id);
        self::assertSame('Hat den Schlüssel', $this->remarkField($path)->getValue());

        self::assertRefusedAt('last_name', $this->save($path, ['last_name' => '', 'example_remark' => 'Hilft beim Fest']));
        self::assertSame([$id => 'Hat den Schlüssel'], self::remarks());

        $this->save($path, ['example_remark' => 'Hilft beim Fest']);
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        self::assertSame([$id => 'Hilft beim Fest'], self::remarks());

        $this->save($path, ['example_remark' => '']);
        self::assertResponseRedirects(sprintf('/members/%d', $id));
        // Whether a cleared remark keeps an empty row is left open.
        self::assertSame([], array_filter(self::remarks(), static fn(string $text): bool => $text !== ''));
        self::assertSame('', $this->remarkField($path)->getValue());
    }

    #[Test]
    public function MEM_07_RemarkGoesWithTheMember(): void
    {
        $svea = self::storeMemberWithRemark('Svea', 'Hat den Schlüssel');
        $piet = self::storeMemberWithRemark('Piet', 'Hilft beim Fest');
        $jonte = self::storeMemberWithRemark('Jonte', 'Streicht den Steg');

        self::deleteMember($svea);
        self::assertSame([$piet => 'Hilft beim Fest', $jonte => 'Streicht den Steg'], self::remarks());

        self::install(on: ['members'], off: ['example']);
        self::deleteMember($piet);
        self::assertSame([$piet => 'Hilft beim Fest', $jonte => 'Streicht den Steg'], self::remarks());

        // One background run: the due task queues the message, which is handled in the same run.
        self::install(on: self::modules());
        self::assertTrue(self::service(CronRunner::class)->run(), 'Another run holds the lock.');
        self::assertSame([$jonte => 'Streicht den Steg'], self::remarks());
    }

    private function remarkField(string $path): FormField
    {
        $form = $this->client->request('GET', $path)->selectButton('Speichern')->form();
        self::assertTrue($form->has('example_remark'), 'The member form has no field "example_remark".');
        $field = $form->get('example_remark');
        self::assertInstanceOf(FormField::class, $field);

        return $field;
    }

    private static function storeMemberWithRemark(string $firstName, string $remark): int
    {
        $id = (int) self::storeMember(self::input($firstName, 'Ankerberg'))->getId();
        self::connection()->insert('example__remark', ['member_id' => $id, 'text' => $remark]);

        return $id;
    }

    private static function deleteMember(int $id): void
    {
        self::service(MemberService::class)->delete(self::stored(Member::class, ['id' => $id]));
    }

    /** @return array<int, string> every remark in the database, by member id */
    private static function remarks(): array
    {
        $remarks = [];
        foreach (self::connection()->fetchAllNumeric('SELECT member_id, text FROM example__remark ORDER BY member_id') as [$member, $text]) {
            $remarks[(int) $member] = (string) $text;
        }

        return $remarks;
    }
}
