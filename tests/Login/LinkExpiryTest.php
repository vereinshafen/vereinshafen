<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;

/** The link of an invitation and of a password reset stops working when its time has passed (SEC-13). */
final class LinkExpiryTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string EMAIL = 'svea@example.org';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const int HOUR = 3600;
    private const int DAY = 86400;

    /** @return iterable<string, array{string, int}> the kind of link and its lifetime in seconds */
    public static function links(): iterable
    {
        yield 'invitation after 7 days' => ['invitation', 7 * self::DAY];
        yield 'member reset after one hour' => ['member reset', self::HOUR];
        yield 'administrator reset after one hour' => ['administrator reset', self::HOUR];
    }

    #[Test]
    #[DataProvider('links')]
    public function SEC_13_ExpiredLinkRefused(string $kind, int $lifetime): void
    {
        self::saveMailSettings();
        self::mockTime();

        [$link, $address, $oldPassword] = match ($kind) {
            'invitation' => [$this->invitation(), self::EMAIL, null],
            'member reset' => $this->memberReset(),
            'administrator reset' => $this->administratorReset(),
            default => self::fail('Unknown kind of link: ' . $kind),
        };

        // The form of the link is opened in time and sent after its time has passed.
        $this->client->restart();
        $fields = self::passwordFields($this->client->request('GET', $link));
        self::assertCount(2, $fields, 'The link is refused while it is valid.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode, 'The password fields stand in no form.');
        $values = [];
        foreach ($fields->extract(['name']) as $name) {
            $values[$name] = self::NEW_PASSWORD;
        }
        $form = $formNode->form();

        self::advance($lifetime + 60);
        $this->client->submit($form, $values);

        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $link))->count(), 'The link still offers a new password after its time has passed.');

        $this->logIn($address, self::NEW_PASSWORD);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The link set a password after its time had passed.');
        if ($oldPassword !== null) {
            $this->logIn($address, $oldPassword);
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The old password no longer logs in.');
        }
    }

    /** Invites a member without a password as the administrator; returns the path of the mailed link. */
    private function invitation(): string
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
        $this->logInAdmin();
        $path = sprintf('/members/%d', $member->getId());
        $buttons = $this->client->request('GET', $path)->selectButton('Einladung senden');
        self::assertCount(1, $buttons, 'The member page offers no invitation.');
        $this->client->submit($buttons->form());
        self::assertResponseRedirects($path);

        return self::mailedLink(self::EMAIL, '/login/invitation/');
    }

    /** @return array{string, string, string} the link, the address and the password before */
    private function memberReset(): array
    {
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->requestReset(self::EMAIL);

        return [self::mailedLink(self::EMAIL, '/login/reset/'), self::EMAIL, self::MEMBER_PASSWORD];
    }

    /** @return array{string, string, string} the link, the address and the password before */
    private function administratorReset(): array
    {
        $this->requestReset(AdminFixture::EMAIL);

        return [self::mailedLink(AdminFixture::EMAIL, '/login/reset/'), AdminFixture::EMAIL, AdminFixture::PASSWORD];
    }
}
