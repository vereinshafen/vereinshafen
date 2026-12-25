<?php

namespace Vereinshafen\Core\Install;

/**
 * Records every password the update page verifies against a hash (in the file UpdatePageTest::$checks names, when
 * set), then verifies it as PHP does. Defined before any test runs, so calls from this namespace reach it.
 */
function password_verify(string $password, string $hash): bool
{
    $checks = \Vereinshafen\Core\Tests\Install\UpdatePageTest::$checks;
    if ($checks !== null) {
        file_put_contents($checks, "checked\n", FILE_APPEND | LOCK_EX);
    }
    $verify = 'password_verify';

    return $verify($password, $hash);
}

namespace Vereinshafen\Core\Tests\Install;

use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Install\PlainResponse;
use Vereinshafen\Core\Install\UpdatePage;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Core\Tests\Support\SecurityKeyFixture;

/**
 * The update page while installed.json holds an older version: the administrator (from LoginTestCase) logs in on it,
 * a member with a login of the module "login" exists to show that a member's account does not start the update.
 */
final class UpdatePageTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string COOKIE = 'vereinshafen_update';
    private const string CLIENT = '203.0.113.7';
    private const string MEMBER_EMAIL = 'svea@example.org';
    private const string OLD_VERSION = '0.0.1';
    /** The interval of the login limit of the update page. */
    private const int THROTTLE_SECONDS = 15 * 60;
    private const int FAILED_ATTEMPTS = 5;
    private const int COOKIE_SECONDS = 2 * 3600;
    private const string PROXY = '10.0.0.1';
    private const int SIMULTANEOUS_LOGINS = 12;
    /** Deadline for the forked logins to start and to end. */
    private const int FORK_SECONDS = 30;

    /** File that records each password check of the update page; null records nothing. */
    public static ?string $checks = null;

    /** @var array<string, mixed> */
    private array $config = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = [
            'DATABASE_URL' => self::databaseUrl(),
            'APP_SECRET' => 'a-secret-of-the-update-page-test',
            'VEREINSHAFEN_DATA_DIR' => self::dataDir(),
        ];
        file_put_contents(self::dataDir() . '/installed.json', json_encode(['version' => self::OLD_VERSION]));
        $this->storeLoginMember('Svea', 'Ankerberg', self::MEMBER_EMAIL);
    }

    protected function tearDown(): void
    {
        if (self::$checks !== null && is_file(self::$checks)) {
            unlink(self::$checks);
        }
        self::$checks = null;
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'no login' => ['no login'];
        yield 'wrong password' => ['wrong password'];
        yield "member's account" => ["member's account"];
        yield 'throttled' => ['throttled'];
        yield 'by e-mail address' => ['by e-mail address'];
        yield 'forged cookie' => ['forged cookie'];
        yield 'expired cookie' => ['expired cookie'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function HOST_04_OnlyTheAdministratorStarts(string $case): void
    {
        $clock = self::mockTime();
        $page = $this->page();
        $before = $this->runState();

        if ($case === 'no login') {
            $response = $this->get($page);
            self::assertSame(503, $response->status, $response->body);
            self::assertNotNull(self::header($response, 'Retry-After'), 'The notice has no Retry-After.');
            self::assertNull(self::cookie($response), 'The notice sets the cookie of the update.');
            $this->assertNothingRan($before);

            return;
        }

        if ($case === 'wrong password') {
            foreach ([AdminFixture::EMAIL] as $login) {
                $response = $this->logInOn($page, $login, 'ein-falsches-Passwort');
                self::assertNull(self::cookie($response), sprintf('A wrong password for "%s" sets the cookie of the update.', $login));
                $this->assertNothingRan($before);
            }

            return;
        }

        if ($case === "member's account") {
            $response = $this->logInOn($page, self::MEMBER_EMAIL, self::MEMBER_PASSWORD);
            self::assertNull(self::cookie($response), "A member's login sets the cookie of the update.");
            $this->assertNothingRan($before);

            return;
        }

        if ($case === 'throttled') {
            for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
                self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, 'ein-falsches-Passwort')));
            }
            $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
            self::assertNull(self::cookie($response), 'The sixth attempt within the interval is not refused.');
            $this->assertNothingRan($before);

            $clock->sleep(self::THROTTLE_SECONDS + 1);
            self::assertNotNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD)), 'The login is still refused after the interval.');

            return;
        }

        $login = AdminFixture::EMAIL;
        $cookie = self::cookie($this->logInOn($page, $login, AdminFixture::PASSWORD));
        self::assertNotNull($cookie, sprintf('The administrator\'s login by "%s" sets no cookie.', $login));
        $started = $this->runState();

        if ($case === 'forged cookie' || $case === 'expired cookie') {
            if ($case === 'forged cookie') {
                $last = substr($cookie, -1);
                $forged = substr($cookie, 0, -1) . ($last === 'a' ? 'b' : 'a');
                $response = $this->get($page, $forged);
            } else {
                $clock->sleep(self::COOKIE_SECONDS + 60);
                $response = $this->get($page, $cookie);
            }
            self::assertSame(503, $response->status, 'A request with the ' . $case . ' is not answered with the notice.');
            $this->assertNothingRan($started);

            return;
        }

        // Each later request with the cookie advances the update by a step.
        $this->get($page, $cookie);
        $first = $this->runState();
        self::assertNotSame($started, $first, 'The request with the cookie ran no step.');
        $this->get($page, $cookie);
        self::assertNotSame($first, $this->runState(), 'The next request with the cookie did not continue the update.');
    }

    #[Test]
    public function SEC_02_FailuresCountPerClientAndAdministrator(): void
    {
        $page = $this->page();
        $before = $this->runState();
        $variants = [
            strtoupper(AdminFixture::EMAIL),
            ucfirst(AdminFixture::EMAIL),
            'vörstand@example.org',
            'vorständ@exámple.org',
            'ｖｏｒｓｔａｎｄ@example.org',
        ];
        self::assertCount(self::FAILED_ATTEMPTS, $variants);

        foreach ($variants as $login) {
            self::assertNull(self::cookie($this->logInOn($page, $login, 'ein-falsches-Passwort')), sprintf('A wrong password for "%s" sets the cookie of the update.', $login));
        }

        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertNull(self::cookie($response), 'The sixth attempt after failures with variants of the address is not refused.');
        $this->assertNothingRan($before);
    }

    #[Test]
    public function SEC_02_SimultaneousFailuresAreCounted(): void
    {
        $page = $this->page();
        $scratch = sys_get_temp_dir() . '/vereinshafen-update-burst-' . bin2hex(random_bytes(6));
        $checks = self::$checks = $scratch . '-checks';
        $go = $scratch . '-go';
        [$path, $values] = $this->loginForm($page, AdminFixture::EMAIL, 'ein-falsches-Passwort');

        $children = [];
        try {
            for ($i = 0; $i < self::SIMULTANEOUS_LOGINS; ++$i) {
                $child = pcntl_fork();
                self::assertNotSame(-1, $child, 'No process could be forked.');
                if ($child === 0) {
                    try {
                        $deadline = microtime(true) + self::FORK_SECONDS;
                        while (!is_file($go) && microtime(true) < $deadline) {
                            usleep(1000);
                            clearstatcache();
                        }
                        $page->handle('POST', $path, self::server('POST', $path), $values, []);
                    } finally {
                        // No destructor may close the connections this process shares with the test.
                        posix_kill(posix_getpid(), SIGKILL);
                    }
                }
                $children[] = $child;
            }
            touch($go);
            self::waitForChildren($children);
            $children = [];
        } finally {
            foreach ($children as $child) {
                posix_kill($child, SIGKILL);
                pcntl_waitpid($child, $status);
            }
            if (is_file($go)) {
                unlink($go);
            }
        }

        $checked = is_file($checks) ? count(file($checks) ?: []) : 0;
        self::assertLessThanOrEqual(self::FAILED_ATTEMPTS, $checked, sprintf('%d simultaneous logins checked the password %d times.', self::SIMULTANEOUS_LOGINS, $checked));
        self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD)), 'After the simultaneous failures the right password is not refused.');
    }

    #[Test]
    public function SEC_02_ClientAddressFollowsTrustedProxies(): void
    {
        $trusted = $this->page(['TRUSTED_PROXIES' => self::PROXY]);
        for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
            $this->logInOn($trusted, AdminFixture::EMAIL, 'ein-falsches-Passwort', self::forwardedFor('198.51.100.1'));
        }
        $other = $this->logInOn($trusted, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::forwardedFor('198.51.100.2'));
        self::assertNotNull(self::cookie($other), 'Failures of one client behind the trusted proxy block another client.');

        // Without trusted proxies the forwarded address is the client's own word: the client is the proxy itself.
        $untrusted = $this->page();
        for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
            $this->logInOn($untrusted, AdminFixture::EMAIL, 'ein-falsches-Passwort', self::forwardedFor('198.51.100.' . (10 + $i)));
        }
        $forged = $this->logInOn($untrusted, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::forwardedFor('198.51.100.99'));
        self::assertNull(self::cookie($forged), 'Without trusted proxies a forwarded address escapes the limit.');
    }

    #[Test]
    public function SEC_02_CookieIsSecureWithHttpsAddress(): void
    {
        $page = $this->page(['APP_URL' => 'https://verein.example']);

        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);

        self::assertNotNull(self::cookie($response), 'The administrator\'s login sets no cookie.');
        self::assertMatchesRegularExpression('/;\s*secure(;|$)/i', (string) self::header($response, 'Set-Cookie'), 'The cookie of the update lacks Secure.');
    }

    #[Test]
    public function SEC_02_RedirectStaysLocal(): void
    {
        $page = $this->page();
        [, $values] = $this->loginForm($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        $requestUri = '//x//evil.example/';
        $path = (string) parse_url($requestUri, PHP_URL_PATH);

        $response = $page->handle('POST', $path, ['REQUEST_URI' => $requestUri] + self::server('POST', $path), $values, []);

        self::assertNotNull(self::cookie($response), 'The administrator\'s login sets no cookie.');
        $location = (string) self::header($response, 'Location');
        self::assertMatchesRegularExpression('#^/(?![/\\\\])#', $location, sprintf('The redirect "%s" is no local path with one leading slash.', $location));
        self::assertNull(parse_url($location, PHP_URL_HOST), sprintf('The redirect "%s" names a host.', $location));
    }

    /** @return iterable<string, array{string}> */
    public static function codeCases(): iterable
    {
        yield 'right code' => ['right code'];
        yield 'recovery code' => ['recovery code'];
        yield 'wrong code' => ['wrong code'];
        yield 'without the tables' => ['without the tables'];
    }

    #[Test]
    #[DataProvider('codeCases')]
    public function IAM_16_UpdatePageAsksCode(string $case): void
    {
        $now = self::mockTime()->now()->getTimestamp();
        $page = $this->page();
        $before = $this->runState();

        if ($case === 'without the tables') {
            $connection = self::connection();
            $tables = ['core__second_factor', 'core__recovery_code'];
            foreach ($tables as $table) {
                $connection->executeStatement(sprintf('ALTER TABLE %s RENAME TO %s_away', $table, $table));
            }
            try {
                $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
            } finally {
                foreach ($tables as $table) {
                    $connection->executeStatement(sprintf('ALTER TABLE %s_away RENAME TO %s', $table, $table));
                }
            }
            self::assertNotNull(self::cookie($response), 'Without the tables of the second factor the password alone does not start the update.');

            return;
        }

        $container = self::getContainer();
        $secret = SecondFactorFixture::totp($container, 'admin', appSecret: (string) $this->config['APP_SECRET']);
        $recoveryCodes = SecondFactorFixture::recoveryCodes($container, 'admin');

        if ($case === 'wrong code') {
            for ($i = 1; $i < self::FAILED_ATTEMPTS; ++$i) {
                self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, 'ein-falsches-Passwort')));
            }
            $cookies = [];
            $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
            self::assertNull(self::cookie($response), 'The password alone sets the cookie of the update for an administrator with a factor.');
            $codePage = $this->codePage($page, $response, $cookies);
            self::assertNotNull($codePage, 'The update page asks no code after the password.');
            $response = $this->submitCode($page, $codePage, self::wrongCode($secret, $now), $cookies);
            self::assertNull(self::cookie($response), 'A wrong code sets the cookie of the update.');
            $this->assertNothingRan($before);

            // The wrong code was the fifth failure: now even the right password and code are refused.
            $cookies = [];
            $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
            $codePage = $this->codePage($page, $response, $cookies);
            if ($codePage !== null) {
                $response = $this->submitCode($page, $codePage, SecondFactorFixture::code($secret, SecondFactorFixture::step($now)), $cookies);
            }
            self::assertNull(self::cookie($response), 'The wrong code did not count as a failed login.');
            $this->assertNothingRan($before);

            return;
        }

        $cookies = [];
        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertNull(self::cookie($response), 'The password alone sets the cookie of the update for an administrator with a factor.');
        $this->assertNothingRan($before);
        $codePage = $this->codePage($page, $response, $cookies);
        self::assertNotNull($codePage, 'The update page asks no code after the password.');

        if ($case === 'recovery code') {
            $links = $codePage->filter('a')->reduce(static fn(Crawler $link): bool => str_contains($link->text(), 'Wiederherstellungscode'));
            if ($links->count() > 0) {
                $codePage = $this->codePage($page, $this->getPath($page, (string) $links->first()->attr('href'), $cookies), $cookies);
                self::assertNotNull($codePage, 'The link to a recovery code leads to no form.');
            }
            $code = $recoveryCodes[0];
        } else {
            $code = SecondFactorFixture::code($secret, SecondFactorFixture::step($now));
        }

        $response = $this->submitCode($page, $codePage, $code, $cookies);
        $cookie = self::cookie($response);
        self::assertNotNull($cookie, sprintf('The %s sets no cookie of the update.', $case));
        $started = $this->runState();
        $this->get($page, $cookie);
        self::assertNotSame($started, $this->runState(), 'The request with the cookie ran no step.');
    }

    /** @return iterable<string, array{bool}> whether the administrator has the app beside the key */
    public static function keyCases(): iterable
    {
        yield 'key only' => [false];
        yield 'key and app' => [true];
    }

    #[Test]
    #[DataProvider('keyCases')]
    public function IAM_23_UpdatePageAcceptsKey(bool $withApp): void
    {
        $clock = self::mockTime();
        $config = ['APP_URL' => SecurityKeyFixture::APP_URL];
        $page = $this->page($config);
        $before = $this->runState();
        $securityKey = SecurityKeyFixture::create();
        $securityKey->store(self::getContainer(), 'admin');
        if ($withApp) {
            SecondFactorFixture::totp(self::getContainer(), 'admin', appSecret: (string) $this->config['APP_SECRET']);
        }

        // Four wrong passwords, then a wrong key: the fifth failure, after which even the right password and key are refused.
        for ($i = 1; $i < self::FAILED_ATTEMPTS; ++$i) {
            self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, 'ein-falsches-Passwort', self::https())));
        }
        $cookies = [];
        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::https());
        self::assertNull(self::cookie($response), 'The password alone sets the cookie of the update for an administrator with a key.');
        [$keyResponse, $keyPage] = $this->keyPage($page, $response, $cookies);
        self::assertNotNull($keyPage, 'The update page asks for no key after the password.');
        self::assertCount($withApp ? 1 : 0, self::codeField($keyPage), $withApp ? 'With the app as well the update page asks no code.' : 'Without an app the update page asks a code.');

        $policy = (string) self::header($keyResponse, 'Content-Security-Policy');
        self::assertSame(1, preg_match("/script-src\\s+'nonce-([^']+)'/", $policy, $nonce), 'The policy of the page allows no script by nonce: ' . $policy);
        self::assertGreaterThan(0, $keyPage->filter(sprintf('script[nonce="%s"]', $nonce[1] ?? ''))->count(), 'The page has no script with the nonce of its policy.');

        $response = $this->submitKey($page, $keyPage, $securityKey, false, $cookies);
        self::assertNull(self::cookie($response), 'A wrong key sets the cookie of the update.');
        $this->assertNothingRan($before);

        $cookies = [];
        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::https());
        [, $keyPage] = $this->keyPage($page, $response, $cookies);
        if ($keyPage !== null) {
            $response = $this->submitKey($page, $keyPage, $securityKey, true, $cookies);
        }
        self::assertNull(self::cookie($response), 'The wrong key did not count as a failed login.');
        $this->assertNothingRan($before);

        // After the interval the right key opens the update.
        $clock->sleep(self::THROTTLE_SECONDS + 1);
        $later = $this->page($config);
        $cookies = [];
        [, $keyPage] = $this->keyPage($later, $this->logInOn($later, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::https()), $cookies);
        self::assertNotNull($keyPage, 'After the interval the update page asks for no key.');
        $again = $cookies;
        $cookie = self::cookie($this->submitKey($later, $keyPage, $securityKey, true, $cookies));
        self::assertNotNull($cookie, 'The right key sets no cookie of the update.');
        self::assertNull(self::cookie($this->submitKey($later, $keyPage, $securityKey, true, $again)), 'The same options served twice.');
        $started = $this->runState();
        $this->get($later, $cookie);
        self::assertNotSame($started, $this->runState(), 'The request with the cookie ran no step.');
    }

    /**
     * Server variables of a request over HTTPS to the APP_URL of the keys, added to those of server().
     *
     * @return array<string, string>
     */
    private static function https(): array
    {
        return SecurityKeyFixture::HTTPS + ['SERVER_NAME' => SecurityKeyFixture::HOST, 'SERVER_PORT' => '443'];
    }

    /**
     * The page offering "Sicherheitsschlüssel verwenden" after the answer (a redirect is followed over HTTPS) and the
     * answer showing it; the page is null when it offers no key.
     *
     * @param array<string, string> $cookies the cookies the browser holds, updated with those the answers set
     *
     * @return array{PlainResponse, ?Crawler}
     */
    private function keyPage(UpdatePage $page, PlainResponse $response, array &$cookies): array
    {
        $cookies = self::cookies($response) + $cookies;
        $location = self::header($response, 'Location');
        if ($location !== null) {
            $path = (string) (parse_url($location, PHP_URL_PATH) ?: '/');
            $query = (string) parse_url($location, PHP_URL_QUERY);
            $server = ['REQUEST_URI' => $path . ($query === '' ? '' : '?' . $query), 'QUERY_STRING' => $query] + self::https() + self::server('GET', $path);
            $response = $page->handle('GET', $path, $server, [], $cookies);
            $cookies = self::cookies($response) + $cookies;
        }
        $crawler = new Crawler($response->body, SecurityKeyFixture::APP_URL . '/');
        $buttons = $crawler->filter('button, input[type="submit"]')->reduce(static fn(Crawler $button): bool => trim($button->text() ?: (string) $button->attr('value')) === 'Sicherheitsschlüssel verwenden');

        return [$response, $buttons->count() > 0 ? $crawler : null];
    }

    /**
     * Answers the request options of the page with the key as the browser would and sends the field "credential" of
     * its form with the cookies over HTTPS.
     *
     * @param array<string, string> $cookies
     */
    private function submitKey(UpdatePage $page, Crawler $keyPage, SecurityKeyFixture $key, bool $rightSignature, array &$cookies): PlainResponse
    {
        $field = $keyPage->filter('form input[name="credential"]');
        self::assertCount(1, $field, 'The page has no form with the field "credential".');
        $formNode = $field->closest('form');
        self::assertNotNull($formNode);
        $form = $formNode->form();
        $values = $form->getPhpValues();
        $values['credential'] = $key->assertionFor(self::requestOptionsIn($keyPage), rightSignature: $rightSignature);
        $path = (string) (parse_url($form->getUri(), PHP_URL_PATH) ?: '/');
        $response = $page->handle('POST', $path, self::https() + self::server('POST', $path), $values, $cookies);
        $cookies = self::cookies($response) + $cookies;

        return $response;
    }

    /** The request options JSON the page hands its script, wherever in an attribute or a script it stands. */
    private static function requestOptionsIn(Crawler $page): string
    {
        $sources = $page->filter('script')->each(static fn(Crawler $script): string => $script->text(null, false));
        foreach ($page->filter('*') as $element) {
            if ($element instanceof DOMElement) {
                foreach ($element->attributes as $attribute) {
                    $sources[] = $attribute->value;
                }
            }
        }
        foreach ($sources as $source) {
            foreach (self::jsonObjects($source) as $json) {
                $value = json_decode($json, true);
                if (is_array($value) && isset($value['challenge'], $value['rpId'])) {
                    return $json;
                }
            }
        }
        self::fail('The page holds no request options for the key.');
    }

    /** @return iterable<string> every balanced {...} in the text, outer ones first */
    private static function jsonObjects(string $text): iterable
    {
        $length = strlen($text);
        for ($start = strpos($text, '{'); $start !== false; $start = strpos($text, '{', $start + 1)) {
            $depth = 0;
            $inString = false;
            for ($i = $start; $i < $length; ++$i) {
                $char = $text[$i];
                if ($inString) {
                    if ($char === '\\') {
                        ++$i;
                    } elseif ($char === '"') {
                        $inString = false;
                    }
                } elseif ($char === '"') {
                    $inString = true;
                } elseif ($char === '{') {
                    ++$depth;
                } elseif ($char === '}' && --$depth === 0) {
                    yield substr($text, $start, $i - $start + 1);
                    break;
                }
            }
        }
    }

    /** A six-digit code the authenticator app does not show around the time. */
    private static function wrongCode(string $secret, int $now): string
    {
        $step = SecondFactorFixture::step($now);
        $valid = [SecondFactorFixture::code($secret, $step - 1), SecondFactorFixture::code($secret, $step), SecondFactorFixture::code($secret, $step + 1)];
        $code = $valid[1];
        while (in_array($code, $valid, true)) {
            $code = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * The page asking for the code after the answer (a redirect is followed); null when it asks none.
     *
     * @param array<string, string> $cookies the cookies the browser holds, updated with those the answers set
     */
    private function codePage(UpdatePage $page, PlainResponse $response, array &$cookies): ?Crawler
    {
        $cookies = self::cookies($response) + $cookies;
        $location = self::header($response, 'Location');
        if ($location !== null) {
            $response = $this->getPath($page, $location, $cookies);
            $cookies = self::cookies($response) + $cookies;
        }
        $crawler = new Crawler($response->body, 'http://localhost/');

        return self::codeField($crawler)->count() === 1 ? $crawler : null;
    }

    /** The one text field of a form without a password field. */
    private static function codeField(Crawler $crawler): Crawler
    {
        $fields = $crawler->filter('form')
            ->reduce(static fn(Crawler $form): bool => $form->filter('input[type="password"]')->count() === 0)
            ->filter('input:not([type]), input[type="text"], input[type="number"], input[type="tel"]');

        return $fields->count() === 1 ? $fields : new Crawler();
    }

    /**
     * Fills the code into the form of the page and sends it with the cookies.
     *
     * @param array<string, string> $cookies
     */
    private function submitCode(UpdatePage $page, Crawler $codePage, string $code, array &$cookies): PlainResponse
    {
        $field = self::codeField($codePage);
        $formNode = $field->closest('form');
        self::assertNotNull($formNode);
        $form = $formNode->form();
        $values = $form->getPhpValues();
        $values[(string) $field->attr('name')] = $code;
        $path = (string) (parse_url($form->getUri(), PHP_URL_PATH) ?: '/');
        $response = $page->handle('POST', $path, self::server('POST', $path), $values, $cookies);
        $cookies = self::cookies($response) + $cookies;

        return $response;
    }

    /** @param array<string, string> $cookies */
    private function getPath(UpdatePage $page, string $uri, array $cookies): PlainResponse
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        $server = ['REQUEST_URI' => $path . ($query === '' ? '' : '?' . $query), 'QUERY_STRING' => $query] + self::server('GET', $path);

        return $page->handle('GET', $path, $server, [], $cookies);
    }

    /**
     * Every cookie the answer sets, by name.
     *
     * @return array<string, string>
     */
    private static function cookies(PlainResponse $response): array
    {
        $header = self::header($response, 'Set-Cookie');
        if ($header === null || preg_match_all('/(?:^|[,;])\s*([A-Za-z0-9_\-]+)=([^;,\s]*)/', $header, $matches, PREG_SET_ORDER) === 0) {
            return [];
        }
        $cookies = [];
        foreach ($matches as [, $name, $value]) {
            if (!in_array(strtolower($name), ['path', 'expires', 'max-age', 'domain', 'samesite'], true)) {
                $cookies[$name] = urldecode($value);
            }
        }

        return $cookies;
    }

    /**
     * Waits for the forked processes to end, with a deadline.
     *
     * @param list<int> $children
     */
    private static function waitForChildren(array $children): void
    {
        $deadline = microtime(true) + self::FORK_SECONDS;
        while ($children !== []) {
            foreach ($children as $index => $child) {
                if (pcntl_waitpid($child, $status, WNOHANG) !== 0) {
                    unset($children[$index]);
                }
            }
            if ($children !== [] && microtime(true) > $deadline) {
                self::fail(sprintf('%d forked logins did not end within %d seconds.', count($children), self::FORK_SECONDS));
            }
            usleep(10000);
        }
    }

    /** @return array<string, string> */
    private static function forwardedFor(string $client): array
    {
        return ['REMOTE_ADDR' => self::PROXY, 'HTTP_X_FORWARDED_FOR' => $client];
    }

    /** @param array<string, mixed> $config added to the configuration of the test */
    private function page(array $config = []): UpdatePage
    {
        return new UpdatePage(dirname(__DIR__, 2), $config + $this->config);
    }

    private function get(UpdatePage $page, ?string $cookie = null): PlainResponse
    {
        return $page->handle('GET', '/', self::server('GET', '/'), [], $cookie === null ? [] : [self::COOKIE => $cookie]);
    }

    /**
     * Fills the login form of the notice with the login and the password and sends it.
     *
     * @param array<string, string> $server added to the server variables of the request
     */
    private function logInOn(UpdatePage $page, string $login, string $password, array $server = []): PlainResponse
    {
        [$path, $values] = $this->loginForm($page, $login, $password);

        return $page->handle('POST', $path, $server + self::server('POST', $path), $values, []);
    }

    /**
     * The address and the values of the login form of the notice, filled with the login and the password.
     *
     * @return array{string, array<string, mixed>}
     */
    private function loginForm(UpdatePage $page, string $login, string $password): array
    {
        $notice = $this->get($page);
        $passwords = (new Crawler($notice->body, 'http://localhost/'))->filter('form input[type="password"]');
        self::assertCount(1, $passwords, 'The notice has no login form.');
        $formNode = $passwords->closest('form');
        self::assertNotNull($formNode);
        $form = $formNode->form();
        $values = $form->getPhpValues();
        $logins = $formNode->filter('input:not([type]), input[type="text"], input[type="email"]');
        self::assertCount(1, $logins, 'The login form has no field for the user name or e-mail address.');
        $values[(string) $logins->attr('name')] = $login;
        $values[(string) $passwords->attr('name')] = $password;
        $path = (string) (parse_url($form->getUri(), PHP_URL_PATH) ?: '/');

        return [$path, $values];
    }

    /** @return array<string, mixed> */
    private static function server(string $method, string $path): array
    {
        return [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $path,
            'REMOTE_ADDR' => self::CLIENT,
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'SERVER_PORT' => '80',
        ];
    }

    private static function header(PlainResponse $response, string $name): ?string
    {
        foreach ($response->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /** The value of the cookie of the update the answer sets, null when it sets none. */
    private static function cookie(PlainResponse $response): ?string
    {
        $header = self::header($response, 'Set-Cookie');
        if ($header === null || preg_match('/(?:^|[\s,;])' . self::COOKIE . '=([^;,\s]+)/', $header, $match) !== 1) {
            return null;
        }

        return urldecode($match[1]);
    }

    /** The stored state of the update run and the installed version; changes when a step runs. */
    private function runState(): string
    {
        $state = self::dataDir() . '/run/update.json';

        return (is_file($state) ? (string) file_get_contents($state) : '') . '|' . (string) file_get_contents(self::dataDir() . '/installed.json');
    }

    private function assertNothingRan(string $before): void
    {
        self::assertSame($before, $this->runState(), 'A step of the update ran.');
    }
}
