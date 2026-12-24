<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Core\Tests\Support\SecurityKeyFixture;
use Vereinshafen\Members\Member\Member;

/**
 * The second step of the login: after the right password an account with a
 * factor is asked for a code or its security key on /login/code (or a
 * recovery code on /login/recovery) and reaches nothing else before.
 */
final class SecondStepTest extends LoginTestCase
{
    private const string MEMBER_ADDRESS = 'anna.berg@example.org';
    private const string CODE_PATH = '/login/code';
    private const string RECOVERY_PATH = '/login/recovery';
    private const string RECOVERY_LINK = 'Wiederherstellungscode verwenden';
    private const int MAX_WRONG_CODES = 5;
    // The interval of the limiter second_step_code in the test environment (config/packages/test/framework.yaml).
    private const int INTERVAL_SECONDS = 2;
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const string KEY_BUTTON = 'Sicherheitsschlüssel verwenden';

    protected function tearDown(): void
    {
        parent::tearDown();
        SecurityKeyFixture::restoreAppUrl();
    }

    /** @return iterable<string, array{bool}> whether the account is the administrator */
    public static function accounts(): iterable
    {
        yield 'member' => [false];
        yield 'administrator' => [true];
    }

    #[Test]
    #[DataProvider('accounts')]
    public function IAM_16_CodeAskedAfterPassword(bool $administrator): void
    {
        [$key, $login, $password] = $this->account($administrator);
        $secret = SecondFactorFixture::totp(self::getContainer(), $key);

        $page = $this->logIn($login, $password);
        $this->assertCodePage($page);

        $this->submitCode($page, SecondFactorFixture::currentCode($secret));
        $this->assertDashboard();
    }

    /** @return iterable<string, array{string}> */
    public static function beforeCodeCases(): iterable
    {
        yield 'a page' => ['page'];
        yield 'a Live Component' => ['component'];
        yield 'the logout' => ['logout'];
    }

    #[Test]
    #[DataProvider('beforeCodeCases')]
    public function IAM_16_NothingReachableBeforeCode(string $case): void
    {
        SecondFactorFixture::totp(self::getContainer(), 'admin');
        $page = $this->logIn(AdminFixture::EMAIL, AdminFixture::PASSWORD);
        $this->assertCodePage($page);

        if ($case === 'page') {
            $this->client->request('GET', '/members');
            self::assertResponseRedirects(null, null, 'A page answered before the code.');
            self::assertStringEndsWith(self::CODE_PATH, (string) $this->client->getResponse()->headers->get('Location'), 'A page does not lead to the code page.');
        } elseif ($case === 'component') {
            $this->client->request('POST', '/_components/Core:DataList', ['data' => '{"props":{}}'], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseStatusCodeSame(403);
        } else {
            $logout = $page->filter('form[action$="/logout"]');
            self::assertCount(1, $logout, 'The code page offers no logout.');
            $this->client->submit($logout->form());
            LoginForm::followRedirects($this->client);
            $this->client->request('GET', '/');
            self::assertResponseRedirects('/login', null, 'The waiting session survived the logout.');
        }
    }

    #[Test]
    public function IAM_16_NewSessionAfterStep(): void
    {
        $member = $this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS);
        $secret = SecondFactorFixture::totp(self::getContainer(), self::key($member));
        $page = $this->logIn(self::MEMBER_ADDRESS);
        $this->assertCodePage($page);
        $waiting = $this->sessionCookie();

        $this->submitCode($page, SecondFactorFixture::currentCode($secret));
        $this->assertDashboard();
        self::assertNotSame($waiting->getValue(), $this->sessionCookie()->getValue(), 'The session id stayed the same after the step.');

        $this->client->getCookieJar()->set($waiting);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The id of the waiting session reaches the dashboard.');
        $this->client->request('GET', '/members');
        self::assertFalse($this->client->getResponse()->isSuccessful(), 'The id of the waiting session reaches a page.');
    }

    #[Test]
    public function IAM_16_WrongCodesSlowedDown(): void
    {
        // The limiter runs on a mocked clock that stands still until the test moves it.
        ClockMock::withClockMock(true);
        try {
            $member = $this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS);
            $secret = SecondFactorFixture::totp(self::getContainer(), self::key($member));
            $page = $this->logIn(self::MEMBER_ADDRESS);
            $this->assertCodePage($page);

            for ($attempt = 1; $attempt <= self::MAX_WRONG_CODES; ++$attempt) {
                $page = $this->submitCode($page, self::wrongCode($secret));
                $this->assertCodePage($page);
            }

            $page = $this->submitCode($page, SecondFactorFixture::currentCode($secret));
            $this->assertRefusedWithWait($page);

            $page = $this->logIn(self::MEMBER_ADDRESS);
            $this->assertCodePage($page);
            $page = $this->submitCode($page, SecondFactorFixture::currentCode($secret));
            $this->assertRefusedWithWait($page);

            ClockMock::sleep(self::INTERVAL_SECONDS + 1);
            $this->submitCode($page, SecondFactorFixture::currentCode($secret));
            $this->assertDashboard();
        } finally {
            ClockMock::withClockMock(false);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function newPasswordCases(): iterable
    {
        yield 'forgotten password' => ['reset'];
        yield 'invitation' => ['invitation'];
    }

    #[Test]
    #[DataProvider('newPasswordCases')]
    public function IAM_16_NewPasswordKeepsFactor(string $case): void
    {
        self::saveMailSettings();
        if ($case === 'reset') {
            $member = $this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS);
            SecondFactorFixture::totp(self::getContainer(), self::key($member));
            $this->requestReset(self::MEMBER_ADDRESS);
            $link = self::mailedLink(self::MEMBER_ADDRESS, '/login/reset/');
        } else {
            $member = $this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS, password: null);
            SecondFactorFixture::totp(self::getContainer(), self::key($member));
            $link = $this->invite($member);
        }

        $this->setPasswordWith($link, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login', null, 'The new password was not set.');

        $this->assertCodePage($this->logIn(self::MEMBER_ADDRESS, self::NEW_PASSWORD));
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The new password alone logs in.');
    }

    #[Test]
    public function IAM_16_UnreadableSecretStillAsked(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        SecondFactorFixture::totp(self::getContainer(), $key, appSecret: 'ein-anderes-APP_SECRET-einer-anderen-Installation');
        $codes = SecondFactorFixture::recoveryCodes(self::getContainer(), $key);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        $this->assertCodePage($page);

        $this->submitRecoveryCode($page, $codes[0]);
        $this->assertDashboard();
    }

    #[Test]
    public function IAM_17_RecoveryCodeAtLogin(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        SecondFactorFixture::totp(self::getContainer(), $key);
        $codes = SecondFactorFixture::recoveryCodes(self::getContainer(), $key);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        $this->assertCodePage($page);
        $this->submitRecoveryCode($page, $codes[0]);
        $this->assertDashboard();

        $page = $this->logIn(self::MEMBER_ADDRESS);
        $this->assertCodePage($page);
        $this->submitRecoveryCode($page, $codes[0]);
        self::assertContains($this->path(), [self::CODE_PATH, self::RECOVERY_PATH], 'A used recovery code left the second step.');
        // The full session has not started: the dashboard still leads back to the step.
        $this->client->request('GET', '/');
        self::assertResponseRedirects(null, null, 'A used recovery code logged in a second time.');
        self::assertMatchesRegularExpression('#(/login/code|/login/recovery)$#', (string) $this->client->getResponse()->headers->get('Location'), 'The refused recovery code ended the second step.');
    }

    #[Test]
    public function IAM_20_KeyAloneAtLogin(): void
    {
        $this->useHttps();
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $securityKey = SecurityKeyFixture::create();
        $securityKey->store(self::getContainer(), $key);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        self::assertCount(0, self::codeField($page), 'The step of an account with a key and no app shows the field "Code".');
        self::assertCount(1, self::keyButtons($page), 'The step offers no "' . self::KEY_BUTTON . '".');
        self::assertTrue(self::opensByItself($page), 'The dialog of the key is not set to open by itself without an app.');
        $waiting = $this->sessionCookie();

        $this->submitKey($page, $securityKey);
        $this->assertDashboard();
        self::assertNotSame($waiting->getValue(), $this->sessionCookie()->getValue(), 'The session id stayed the same after the key.');

        // With the app as well, the step shows the field "Code" beside the button and waits for a click.
        SecondFactorFixture::totp(self::getContainer(), $key);
        $page = $this->logIn(self::MEMBER_ADDRESS);
        $this->assertCodePage($page);
        self::assertCount(1, self::keyButtons($page), 'With the app as well the step offers no "' . self::KEY_BUTTON . '".');
        self::assertFalse(self::opensByItself($page), 'With the app as well the dialog of the key opens by itself.');
    }

    #[Test]
    public function IAM_16_WrongKeysSlowedDown(): void
    {
        // The limiter runs on a mocked clock that stands still until the test moves it.
        ClockMock::withClockMock(true);
        try {
            $this->useHttps();
            $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
            $securityKey = SecurityKeyFixture::create();
            $securityKey->store(self::getContainer(), $key);
            $page = $this->logIn(self::MEMBER_ADDRESS);

            for ($attempt = 1; $attempt <= self::MAX_WRONG_CODES; ++$attempt) {
                $page = $this->submitKey($page, $securityKey, rightSignature: false);
                self::assertGreaterThan(0, $page->filter('.alert-danger, .invalid-feedback')->count(), sprintf('The wrong key answer %d shows no error.', $attempt));
            }

            $page = $this->submitKey($page, $securityKey);
            self::assertGreaterThan(0, $page->filter('.alert-danger, .invalid-feedback')->count(), 'The refused key shows no error.');
            self::assertFalse(LoginForm::isLoggedIn($this->client), 'The right key logged in after five wrong answers.');
        } finally {
            ClockMock::withClockMock(false);
        }
    }

    #[Test]
    public function IAM_17_RecoveryCodeForKeyOnlyAccount(): void
    {
        $this->useHttps();
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        SecurityKeyFixture::create()->store(self::getContainer(), $key);
        $codes = SecondFactorFixture::recoveryCodes(self::getContainer(), $key);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        self::assertCount(1, self::keyButtons($page), 'The step offers no "' . self::KEY_BUTTON . '".');
        $this->submitRecoveryCode($page, $codes[0]);
        $this->assertDashboard();
    }

    /** Switches to an installation with an https APP_URL: a new kernel and client sending requests over HTTPS. */
    private function useHttps(): void
    {
        SecurityKeyFixture::useAppUrl();
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->setServerParameters(SecurityKeyFixture::HTTPS);
    }

    /** The buttons "Sicherheitsschlüssel verwenden". */
    private static function keyButtons(Crawler $page): Crawler
    {
        return $page->filter('button, input[type="submit"]')->reduce(static fn(Crawler $button): bool => trim($button->text() ?: (string) $button->attr('value')) === self::KEY_BUTTON);
    }

    /** The element that asks the browser for the key, with the request options. */
    private static function keyRequest(Crawler $page): Crawler
    {
        $requests = $page->filter('[data-security-key-mode-value="get"][data-security-key-options-value]');
        self::assertCount(1, $requests, 'The step does not ask the browser for a key.');

        return $requests;
    }

    /** Whether the dialog of the key is set to open by itself (Stimulus reads a missing value, "false" and "0" as off). */
    private static function opensByItself(Crawler $page): bool
    {
        $auto = self::keyRequest($page)->attr('data-security-key-auto-value');

        return $auto !== null && !in_array($auto, ['false', '0'], true);
    }

    /** Answers the request options of the step with the key as the browser would and sends its form; returns the page it leads to. */
    private function submitKey(Crawler $page, SecurityKeyFixture $key, bool $rightSignature = true): Crawler
    {
        $options = (string) self::keyRequest($page)->attr('data-security-key-options-value');
        $answer = $page->filter('[data-security-key-target="response"]');
        self::assertCount(1, $answer, 'The step has no field for the browser\'s answer.');
        $form = $answer->closest('form');
        self::assertNotNull($form, 'The field for the browser\'s answer stands in no form.');
        $this->client->submit($form->form(), [(string) $answer->attr('name') => $key->assertionFor($options, rightSignature: $rightSignature)]);

        return LoginForm::followRedirects($this->client);
    }

    /**
     * Key, login and password of the account with the given kind; a member is stored first.
     *
     * @return array{string, string, string}
     */
    private function account(bool $administrator): array
    {
        if ($administrator) {
            return ['admin', AdminFixture::EMAIL, AdminFixture::PASSWORD];
        }

        return [self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS)), self::MEMBER_ADDRESS, self::MEMBER_PASSWORD];
    }

    /** The page is the code page with the field "Code", and the session is not logged in yet. */
    private function assertCodePage(Crawler $page): void
    {
        self::assertSame(self::CODE_PATH, $this->path(), 'The browser is not on the code page.');
        self::assertCount(1, self::codeField($page), 'The code page has no field "Code".');
    }

    private function assertDashboard(): void
    {
        self::assertSame('/', $this->path(), 'The step did not lead to the dashboard.');
        self::assertResponseStatusCodeSame(200);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The session is not logged in after the step.');
    }

    /** A right code refused because of the wrong ones before: still in the step, with the time to wait. */
    private function assertRefusedWithWait(Crawler $page): void
    {
        self::assertSame(self::CODE_PATH, $this->path(), 'The refused code left the code page.');
        $errors = $page->filter('.alert-danger, .invalid-feedback');
        self::assertGreaterThan(0, $errors->count(), 'The refused code shows no error.');
        self::assertMatchesRegularExpression('/\d+\s*Minute/u', implode(' ', $errors->each(static fn(Crawler $node): string => $node->text())), 'The refusal does not say how long to wait.');
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The right code logged in after five wrong ones.');
    }

    /** The input labelled exactly "Code". */
    private static function codeField(Crawler $page): Crawler
    {
        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => trim($label->text()) === 'Code');
        if ($labels->count() !== 1) {
            return $labels;
        }

        return $page->filter('#' . $labels->attr('for'));
    }

    /** Sends the code in the field "Code"; returns the page it leads to. */
    private function submitCode(Crawler $page, string $code): Crawler
    {
        $field = self::codeField($page);
        self::assertCount(1, $field, 'The page has no field "Code".');
        $form = $field->closest('form');
        self::assertNotNull($form, 'The field "Code" stands in no form.');
        $this->client->submit($form->form(), [(string) $field->attr('name') => $code]);

        return LoginForm::followRedirects($this->client);
    }

    /** Follows "Wiederherstellungscode verwenden" from the code page and sends the code in the one text field there. */
    private function submitRecoveryCode(Crawler $codePage, string $code): Crawler
    {
        $links = $codePage->filter('a')->reduce(static fn(Crawler $link): bool => trim($link->text()) === self::RECOVERY_LINK);
        self::assertCount(1, $links, 'The code page has no link "' . self::RECOVERY_LINK . '".');
        $page = $this->client->click($links->link());
        self::assertSame(self::RECOVERY_PATH, $this->path(), 'The link does not lead to the recovery page.');

        $fields = $page->filter('form input:not([type="hidden"]):not([type="checkbox"]):not([type="password"]):not([type="submit"])');
        self::assertCount(1, $fields, 'The recovery page has not exactly one text field.');
        $form = $fields->closest('form');
        self::assertNotNull($form);
        $this->client->submit($form->form(), [(string) $fields->attr('name') => $code]);

        return LoginForm::followRedirects($this->client);
    }

    /** A code of six digits that is none of the codes the app shows around now. */
    private static function wrongCode(string $secret): string
    {
        $step = SecondFactorFixture::step();
        $near = array_map(static fn(int $offset): string => SecondFactorFixture::code($secret, $step + $offset), range(-2, 2));
        $candidate = 0;
        while (in_array(sprintf('%06d', $candidate), $near, true)) {
            ++$candidate;
        }

        return sprintf('%06d', $candidate);
    }

    private function path(): string
    {
        return $this->client->getRequest()->getPathInfo();
    }

    /** The session cookie of the client. */
    private function sessionCookie(): Cookie
    {
        $factory = self::getContainer()->get('session.factory');
        self::assertInstanceOf(SessionFactoryInterface::class, $factory);
        $cookie = $this->client->getCookieJar()->get($factory->createSession()->getName());
        self::assertNotNull($cookie, 'The client has no session.');

        return $cookie;
    }

    /** Sends the invitation on the member's page as the logged-in administrator; returns the path of the mailed link. */
    private function invite(Member $member): string
    {
        $this->logInAdmin();
        $buttons = $this->client->request('GET', sprintf('/members/%d', $member->getId()))->selectButton('Einladung senden');
        self::assertCount(1, $buttons, 'The member page offers no invitation.');
        $this->client->submit($buttons->form());
        LoginForm::followRedirects($this->client);

        return self::mailedLink(self::MEMBER_ADDRESS, '/login/invitation/');
    }
}
