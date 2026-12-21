<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

/**
 * Base of the tests of "Meine Daten": the switches "Mitglieder-Anmeldung" and
 * "Eigene Daten bearbeiten" are on once storeOwner() has run, and the client is
 * logged in as the administrator until the test logs the member in.
 *
 * The member of these tests is Svea Ankerberg with the address OWNER_EMAIL, who
 * joined in 2019, lives at OWNER_STREET and may log in.
 */
abstract class SelfServiceTestCase extends LoginTestCase
{
    public const string PAGE = '/members/me';
    public const string LINK_PREFIX = '/members/me/email/';
    public const string OWNER_EMAIL = 'svea@example.org';
    public const string OWNER_STREET = 'Am Alten Hafen 7';

    /**
     * Turns "Mitglieder-Anmeldung" and, unless $selfService is false, "Eigene Daten bearbeiten" on and stores the member.
     *
     * @param array<int, string> $values field id => stored text of custom fields
     */
    protected function storeOwner(?Status $status = null, ?Rank $rank = null, array $values = [], bool $selfService = true): Member
    {
        $this->switchMemberLogin(true);
        if ($selfService) {
            $this->switchSelfService(true);
        }

        $input = self::input('Svea', 'Ankerberg', $status, $rank);
        $input->nickname = 'Ankerchen';
        $input->email = self::OWNER_EMAIL;
        $input->street = self::OWNER_STREET;
        $input->postalCode = '1010';
        $input->city = 'Wien';
        $input->country = 'AT';
        $input->periods = [self::period('2019-03-01')];
        $member = self::storeMember($input, $values);
        $this->grantLoginRole($member);
        self::setPassword($member, self::MEMBER_PASSWORD);

        return $member;
    }

    /** A custom text field, marked "Mitglied darf ändern" or not. */
    protected static function storeOwnField(string $key, string $label, bool $memberEditable, int $position = 1): Field
    {
        return self::store(new Field($key, $label, FieldType::Text, [], $position, true, false, $memberEditable));
    }

    /** The form of "Meine Daten" on the page, the one with the button "Speichern". */
    protected static function ownForm(Crawler $page): Form
    {
        $buttons = $page->selectButton('Speichern');
        self::assertGreaterThan(0, $buttons->count(), 'The page has no button "Speichern".');

        return $buttons->form();
    }

    /** Ends the client's session and logs the member in through the login form. */
    protected function logInOwner(): void
    {
        $this->logIn(self::OWNER_EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');
    }

    /**
     * Opens "Meine Daten" and saves its form with these values changed; redirects are not followed.
     *
     * @param array<string, string> $values field name => value
     */
    protected function saveOwnData(array $values): Crawler
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);

        return $this->client->submit(self::ownForm($page), $values);
    }

    /** Ends the client's session, opens the link of a confirmation mail and presses the button of its page, if the page offers one. */
    protected function confirmWith(string $link): void
    {
        $this->client->restart();
        $page = $this->client->request('GET', $link);
        $forms = $page->filter('main form');
        if ($this->client->getResponse()->getStatusCode() === 200 && $forms->count() > 0) {
            $this->client->submit($forms->first()->form());
        }
    }

    /**
     * Subject and body of every queued mail to the address, oldest first.
     *
     * @return list<string>
     */
    protected static function mailsTo(string $address): array
    {
        $mails = self::connection()->fetchAllNumeric(
            'SELECT subject, body FROM core__mail_message WHERE LOWER(recipient) LIKE ? ORDER BY id',
            ['%' . strtolower($address) . '%'],
        );

        return array_map(static fn(array $mail): string => $mail[0] . "\n" . $mail[1], $mails);
    }

    protected static function owner(Member $member): Member
    {
        return self::stored(Member::class, ['id' => $member->getId()]);
    }
}
