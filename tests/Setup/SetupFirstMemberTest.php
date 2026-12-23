<?php

namespace Vereinshafen\Core\Tests\Setup;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Members\Member\Member;

/**
 * The second page of the setup, "Erstes Mitglied": it can be skipped, nothing
 * is stored before it is sent, and the member it asks for logs in at once.
 */
final class SetupFirstMemberTest extends BackupFixture
{
    private const string FIRST_NAME = 'Svea';
    private const string LAST_NAME = 'Ankerberg';
    private const string EMAIL = 'Svea.Ankerberg@Example.org';
    private const string PASSWORD = 'mein-Passwort-an-Bord';

    /** The fields of the second page, filled in validly. */
    private const array VALID = [
        'first_member[first_name]' => self::FIRST_NAME,
        'first_member[last_name]' => self::LAST_NAME,
        'first_member[email]' => self::EMAIL,
        'first_member[password][first]' => self::PASSWORD,
        'first_member[password][second]' => self::PASSWORD,
    ];

    protected static function modules(): array
    {
        return ['members', 'finance', 'mass_mail', 'login'];
    }

    #[Test]
    public function OPS_10_FirstPageStoresNothing(): void
    {
        self::removeAdministrator();
        self::assertNothingStored('before the setup');

        $page = $this->sendFirstPage();

        $text = $page->text();
        foreach (['Vorname', 'Nachname', 'E-Mail-Adresse', 'Passwort'] as $label) {
            self::assertStringContainsString($label, $text, sprintf('The second page does not ask for "%s".', $label));
        }
        foreach (['Einrichtung abschließen', 'Überspringen'] as $button) {
            self::assertCount(1, $page->selectButton($button), sprintf('The second page has no button "%s".', $button));
        }
        self::assertNothingStored('after the first page');
    }

    #[Test]
    public function OPS_10_SkipEndsSetup(): void
    {
        $page = $this->sendFirstPage();

        $this->client->submit($page->selectButton('Überspringen')->form(), self::VALID);

        self::assertResponseRedirects('/login', 303);
        self::assertSame(1, self::countRows('core__admin'), 'Skipping created no administrator.');
        self::assertSame('TSV Hafenstadt 1898 e. V.', self::service(Settings::class)->get('club.name'), 'Skipping stored no club name.');
        self::assertGreaterThan(0, self::countRows('core__area'), 'Skipping created no area.');
        self::assertSame(['Finanzprüfer', 'Mitglied', 'Vorstand'], self::roleNames(), 'Skipping did not leave the three roles.');
        self::assertSame(0, self::countRows('members__member'), 'Skipping stored the member typed on the second page.');
        self::assertSame(0, self::countRows('core__role_grant'), 'Somebody holds a role after skipping.');
    }

    /** @return iterable<string, array{array<string, string>, string}> the changed fields and the field that carries the error */
    public static function invalidMembers(): iterable
    {
        yield "the administrator's address in other case with spaces around" => [
            ['first_member[email]' => '  ' . strtoupper(AdminFixture::EMAIL) . ' '],
            'first_member[email]',
        ];
        yield 'password of 11 characters' => [
            ['first_member[password][first]' => 'abcdefghijk', 'first_member[password][second]' => 'abcdefghijk'],
            'first_member[password][first]',
        ];
        yield 'the two passwords differ' => [
            ['first_member[password][second]' => 'ein-anderes-Passwort-an-Bord'],
            'first_member[password][first]',
        ];
        yield 'last name empty' => [
            ['first_member[last_name]' => ''],
            'first_member[last_name]',
        ];
    }

    /** @param array<string, string> $changes */
    #[Test]
    #[DataProvider('invalidMembers')]
    public function OPS_10_InvalidFirstMemberStoresNothing(array $changes, string $wrongField): void
    {
        $page = $this->sendFirstPage();

        $answer = $this->client->submit($page->selectButton('Einrichtung abschließen')->form(), array_merge(self::VALID, $changes));

        self::assertResponseStatusCodeSame(422);
        $input = $answer->filter(sprintf('[name="%s"]', $wrongField));
        self::assertCount(1, $input, 'The second page is not shown again.');
        self::assertTrue(
            str_contains((string) $input->attr('class'), 'is-invalid') || $input->attr('aria-invalid') === 'true',
            sprintf('The field %s carries no error.', $wrongField)
        );
        self::assertNothingStored('after an invalid second page');
    }

    #[Test]
    public function OPS_10_LostSessionReturnsToFirstPage(): void
    {
        $page = $this->sendFirstPage();
        $form = $page->selectButton('Einrichtung abschließen')->form();

        // The session ends: the browser forgets its cookie.
        $this->client->getCookieJar()->clear();
        $this->client->submit($form, self::VALID);

        self::assertResponseRedirects('/setup', 303);
        $first = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $first->filter('[name="club_name"]'), 'The setup does not lead back to the first page.');
        self::assertCount(0, $first->filter('[name^="first_member"]'), 'The setup shows the second page without the first.');
        self::assertNothingStored('after the second page without a session');
    }

    #[Test]
    public function OPS_10_FirstMemberLogsIn(): void
    {
        $page = $this->sendFirstPage();
        self::assertSame([], self::mailIds(), 'A mail was queued before the setup ended.');

        $this->client->submit($page->selectButton('Einrichtung abschließen')->form(), self::VALID);
        self::assertResponseRedirects('/login', 303);

        $members = self::service(EntityManagerInterface::class)->getRepository(Member::class)->findAll();
        self::assertCount(1, $members, 'The setup did not store exactly the first member.');
        $member = $members[0];
        self::assertSame(self::FIRST_NAME, $member->getFirstName());
        self::assertSame(self::LAST_NAME, $member->getLastName());
        self::assertSame(self::EMAIL, $member->getEmail());

        $grants = self::service(RoleGranting::class)->grantsOf('member:' . $member->getId());
        self::assertSame(
            [['Mitglied', null], ['Vorstand', null]],
            array_map(static fn(RoleGrant $grant): array => [$grant->getRole()->getName(), $grant->getArea()?->getId()], $grants),
            'The first member does not hold "Mitglied" and "Vorstand" everywhere.'
        );

        $this->client->restart();
        LoginForm::submit($this->client, self::EMAIL, self::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The first member cannot log in with the typed password.');
        self::assertSame([], self::mailIds(), 'The setup queued a mail.');
    }

    /** No administrator, no club name, no area, no role and no member are stored. */
    private static function assertNothingStored(string $when): void
    {
        self::assertSame(0, self::countRows('core__admin'), 'An administrator is stored ' . $when . '.');
        self::assertNull(self::service(Settings::class)->get('club.name'), 'The club name is stored ' . $when . '.');
        self::assertSame(0, self::countRows('core__area'), 'An area is stored ' . $when . '.');
        self::assertSame(0, self::countRows('core__role'), 'A role is stored ' . $when . '.');
        self::assertSame(0, self::countRows('members__member'), 'A member is stored ' . $when . '.');
    }

    private static function countRows(string $table): int
    {
        return (int) self::connection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    /** @return list<string> the names of the stored roles, sorted */
    private static function roleNames(): array
    {
        $names = array_map(strval(...), self::connection()->fetchFirstColumn('SELECT name FROM core__role'));
        sort($names, SORT_STRING);

        return $names;
    }
}
