<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;

final class MemberPasswordTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const int CURRENT = 0;
    private const int NEW_FIRST = 1;

    /** @return iterable<string, array{string, string, string, int|null}> current, new, repeated, the refused field (position among the password fields) or null when saved */
    public static function changes(): iterable
    {
        yield 'valid change' => [self::MEMBER_PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD, null];
        yield 'wrong current password' => ['ein-falsches-Passwort', self::NEW_PASSWORD, self::NEW_PASSWORD, self::CURRENT];
        yield 'new password under 12 characters' => [self::MEMBER_PASSWORD, 'elf-Zeichen', 'elf-Zeichen', self::NEW_FIRST];
        yield 'two differing new passwords' => [self::MEMBER_PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD . '-anders', self::NEW_FIRST];
    }

    #[Test]
    #[DataProvider('changes')]
    public function IAM_10_ChangesOwnPassword(string $current, string $new, string $repeated, ?int $refusedField): void
    {
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');

        $page = $this->client->request('GET', '/login/password');
        self::assertResponseStatusCodeSame(200);
        $fields = $page->filter('input[type="password"]');
        self::assertCount(3, $fields, 'The page does not ask for the current password and the new one twice.');
        $names = $fields->extract(['name']);
        $page = $this->client->submit($page->selectButton('Speichern')->form(), [
            $names[0] => $current,
            $names[1] => $new,
            $names[2] => $repeated,
        ]);

        if ($refusedField === null) {
            self::assertResponseRedirects();
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The session that changed the password was logged out.');
            $this->logIn(self::EMAIL, self::NEW_PASSWORD);
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The new password does not log in.');
            $this->logIn(self::EMAIL);
            self::assertFalse(LoginForm::isLoggedIn($this->client), 'The old password still logs in.');

            return;
        }

        self::assertFalse($this->client->getResponse()->isRedirection(), 'The invalid input was accepted.');
        self::assertCount(
            1,
            $page->filter(sprintf('input[name="%s"].is-invalid', $names[$refusedField])),
            sprintf('The error is not shown at the field %s.', $names[$refusedField]),
        );
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The old password no longer logs in.');
        foreach (array_unique([$new, $repeated]) as $refused) {
            $this->logIn(self::EMAIL, $refused);
            self::assertFalse(LoginForm::isLoggedIn($this->client), 'A refused new password logs in.');
        }
    }
}
