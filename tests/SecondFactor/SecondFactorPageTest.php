<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Core\SecondFactor\FactorCheck;
use Vereinshafen\Core\SecondFactor\RecoveryCodes;
use Vereinshafen\Core\Settings\SecretBox;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Core\Tests\Support\SecurityKeyFixture;

/**
 * The page "Zweiter Faktor" (/system/second-factor) with the set-up of the
 * authenticator app and of security keys, and the forced set-up after the
 * password (/login/setup).
 */
final class SecondFactorPageTest extends LoginTestCase
{
    private const string PAGE = '/system/second-factor';
    private const string SETUP_PATH = '/login/setup';
    private const string MEMBER_ADDRESS = 'anna.berg@example.org';
    private const string SAVED_LABEL = 'Ich habe die Codes gesichert';
    private const string WRONG_PASSWORD = 'ein-falsches-Passwort';
    /** Recovery codes as shown: four groups of four characters. */
    private const string RECOVERY_CODE_PATTERN = '/(?<![a-z0-9])[a-z2-9]{4}(?:[- ][a-z2-9]{4}){3}(?![a-z0-9])/';
    /** The secret as text: upper-case Base32 in groups of four, at least eight groups. */
    private const string SECRET_PATTERN = '/(?<![A-Z2-7])[A-Z2-7]{4}(?: [A-Z2-7]{4}){7,}(?![A-Z2-7])/';
    private const string KEYS_CARD = 'Sicherheitsschlüssel und Passkeys';
    private const string ADD = 'Hinzufügen';
    private const string FORCED_KEY = 'Stattdessen Sicherheitsschlüssel einrichten';
    private const string KEY_NAME = 'Schlüssel am Bund';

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
    public function IAM_12_SetUpAuthenticatorApp(bool $administrator): void
    {
        [$key, $password] = $this->logInAccount($administrator);

        $page = $this->passCodes($this->startSetUp($password));
        self::assertGreaterThan(0, $page->filter('svg')->count(), 'The set-up shows no QR code.');
        self::secret($page);

        $page = $this->submitCode($page, self::wrongCode(self::secret($page)));
        self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), $key), 'A wrong first code stored the factor.');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), $key), 'A wrong first code stored the recovery codes.');

        $page = $this->submitCode($page, SecondFactorFixture::currentCode(self::secret($page)));
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), $key), 'The right first code did not store the factor.');
        self::assertSame(self::PAGE, $this->path(), 'The set-up does not end on the page "Zweiter Faktor".');
        self::assertGreaterThan(0, self::buttons($page, 'Entfernen')->count(), 'The page offers no removal after the set-up.');
    }

    #[Test]
    public function IAM_17_CodesBeforeFactor(): void
    {
        $this->logInAdmin();
        $page = $this->startSetUp(AdminFixture::PASSWORD);

        $codes = self::recoveryCodesOn($page);
        self::assertCount(10, $codes, 'The set-up does not start with ten recovery codes.');
        self::assertCount(10, array_unique($codes), 'The recovery codes are not all different.');
        self::assertSame(0, $page->filter('svg')->count(), 'The QR code is shown with the recovery codes.');
        self::assertDoesNotMatchRegularExpression(self::SECRET_PATTERN, self::text($page), 'The secret is shown with the recovery codes.');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'The recovery codes are stored before the factor.');

        // Without "Ich habe die Codes gesichert" the set-up does not go on.
        [, $form] = self::savedCheckbox($page);
        $page = $this->submit($form);
        self::assertSame(0, $page->filter('svg')->count(), 'The set-up went on without "' . self::SAVED_LABEL . '".');

        $page = $this->passCodes($page);
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'The recovery codes are stored before the factor.');

        $this->submitCode($page, SecondFactorFixture::currentCode(self::secret($page)));
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'The factor was not stored.');
        $stored = array_map(strval(...), self::connection()->fetchFirstColumn('SELECT code_hash FROM core__recovery_code WHERE principal = ?', ['admin']));
        sort($stored);
        $shown = array_map(static fn(string $code): string => RecoveryCodes::hash($code), $codes);
        sort($shown);
        self::assertSame($shown, $stored, 'The stored recovery codes are not the ones shown.');
    }

    #[Test]
    public function IAM_17_LeftSetUpLeavesNothing(): void
    {
        $this->logInAdmin();

        $this->startSetUp(AdminFixture::PASSWORD);
        $this->client->request('GET', '/');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'A set-up left after the codes left codes.');
        self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'A set-up left after the codes left a factor.');

        $page = $this->passCodes($this->startSetUp(AdminFixture::PASSWORD));
        self::secret($page);
        $this->client->request('GET', '/');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'A set-up left after the QR code left codes.');
        self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'A set-up left after the QR code left a factor.');
    }

    #[Test]
    public function IAM_18_ForcedSetUp(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $role = AccessFixture::role(self::getContainer(), 'Bootswart', []);
        $role->setSecondFactorRequired(true);
        AccessFixture::grant(self::getContainer(), self::store($role), $key, null);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        self::assertSame(self::SETUP_PATH, $this->path(), 'The password does not lead to the set-up.');

        $this->client->request('GET', self::PAGE);
        self::assertResponseRedirects(null, null, 'Another page answered before the set-up.');
        self::assertStringEndsWith(self::SETUP_PATH, (string) $this->client->getResponse()->headers->get('Location'), 'Another page does not lead to the set-up.');
        $this->client->request('POST', '/_components/Core:DataList', ['data' => '{"props":{}}'], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(0, $page->filter('input[type="password"]')->count(), 'The forced set-up asks for the password.');
        $page = $this->passCodes($page);
        $this->submitCode($page, SecondFactorFixture::currentCode(self::secret($page)));
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), $key), 'The forced set-up stored no factor.');
        self::assertSame('/', $this->path(), 'The set-up does not lead to the dashboard.');
        self::assertResponseStatusCodeSame(200);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The session is not logged in after the set-up.');
    }

    /** @return iterable<string, array{string}> */
    public static function passwordCases(): iterable
    {
        yield 'setting up' => ['setup'];
        yield 'removing' => ['remove'];
    }

    #[Test]
    #[DataProvider('passwordCases')]
    public function IAM_12_PasswordAskedAgain(string $case): void
    {
        $this->logInAdmin();

        if ($case === 'setup') {
            $page = $this->startSetUp(self::WRONG_PASSWORD);
            self::assertSame([], self::recoveryCodesOn($page), 'A wrong password led to the recovery codes.');
            self::assertSame(0, $page->filter('svg')->count(), 'A wrong password led to the QR code.');
            self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'A wrong password stored a factor.');
            self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'A wrong password stored recovery codes.');

            return;
        }

        SecondFactorFixture::totp(self::getContainer(), 'admin');
        SecondFactorFixture::recoveryCodes(self::getContainer(), 'admin');
        $this->removeWith(self::WRONG_PASSWORD);
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'A wrong password removed the factor.');
        self::assertSame(10, SecondFactorFixture::unusedRecoveryCodeCount(self::getContainer(), 'admin'), 'A wrong password changed the recovery codes.');

        // Shows as well that the refused removal was a valid request.
        $this->removeWith(AdminFixture::PASSWORD);
        self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'The right password does not remove the factor.');
    }

    #[Test]
    public function IAM_17_PageShowsCodesLeft(): void
    {
        $this->logInAdmin();
        SecondFactorFixture::totp(self::getContainer(), 'admin');
        $codes = SecondFactorFixture::recoveryCodes(self::getContainer(), 'admin');

        self::assertSame(10, $this->codesLeftOnPage(), 'The page does not show ten codes left.');

        $check = new FactorCheck(self::connection(), self::service(SecretBox::class), new NativeClock());
        self::assertTrue($check->useRecoveryCode('admin', $codes[0]), 'A recovery code does not work.');

        self::assertSame(9, $this->codesLeftOnPage(), 'The page does not show one code fewer after one was used.');
    }

    #[Test]
    public function IAM_20_KeysOfferedOnlyOverHttps(): void
    {
        // Over plain HTTP (APP_URL of the test environment): no key, the app is still set up.
        $this->logInAdmin();
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, self::offers($page, self::ADD)->count(), 'Over plain HTTP the page offers to add a key.');
        $page = $this->passCodes($this->startSetUp(AdminFixture::PASSWORD));
        $this->submitCode($page, SecondFactorFixture::currentCode(self::secret($page)));
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), 'admin'), 'Over plain HTTP the app is not set up.');

        // Over HTTPS the card of the keys offers "Hinzufügen", and a key is added with its name.
        $this->useHttps();
        $this->logInAdmin();
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(self::KEYS_CARD, self::text($page), 'The page has no card "' . self::KEYS_CARD . '".');
        $page = $this->startKeySetUp(AdminFixture::PASSWORD);
        $this->submitKey($page, self::KEY_NAME, SecurityKeyFixture::create());

        self::assertSame([self::KEY_NAME], self::keyLabels('admin'), 'The key was not stored with its name.');
        $page = $this->client->request('GET', self::PAGE);
        self::assertStringContainsString(self::KEY_NAME, self::text($page), 'The page does not list the key with its name.');
    }

    #[Test]
    public function IAM_12_KeyAsksPasswordAgain(): void
    {
        $this->useHttps();
        $this->logInAdmin();

        $page = $this->startKeySetUp(self::WRONG_PASSWORD);
        self::assertSame([], self::recoveryCodesOn($page), 'A wrong password led to the recovery codes.');
        self::assertFalse(self::hasKeyStage($page), 'A wrong password led to the key step.');
        self::assertSame([], self::keyLabels('admin'), 'A wrong password stored a key.');

        // With the app beside it the key is not the last factor.
        SecondFactorFixture::totp(self::getContainer(), 'admin');
        $id = SecurityKeyFixture::create()->store(self::getContainer(), 'admin', self::KEY_NAME);
        $this->removeKeyWith($id, self::WRONG_PASSWORD);
        self::assertSame([self::KEY_NAME], self::keyLabels('admin'), 'A wrong password removed the key.');

        // Shows as well that the refused removal was a valid request.
        $this->removeKeyWith($id, AdminFixture::PASSWORD);
        self::assertSame([], self::keyLabels('admin'), 'The right password does not remove the key.');
    }

    #[Test]
    public function IAM_17_CodesBeforeFirstKey(): void
    {
        $this->useHttps();
        $this->logInAdmin();

        $page = $this->startKeySetUp(AdminFixture::PASSWORD);
        $codes = self::recoveryCodesOn($page);
        self::assertCount(10, $codes, 'The key set-up does not start with ten recovery codes.');
        self::assertCount(10, array_unique($codes), 'The recovery codes are not all different.');
        self::assertFalse(self::hasKeyStage($page), 'The key step is shown with the recovery codes.');

        // Without "Ich habe die Codes gesichert" the set-up does not go on.
        [, $form] = self::savedCheckbox($page);
        $page = $this->submit($form);
        self::assertFalse(self::hasKeyStage($page), 'The key step came without "' . self::SAVED_LABEL . '".');

        $this->client->request('GET', '/');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'A key set-up left at the codes left codes.');
        self::assertSame([], self::keyLabels('admin'), 'A key set-up left at the codes left a key.');

        $page = $this->passCodes($this->startKeySetUp(AdminFixture::PASSWORD));
        self::assertTrue(self::hasKeyStage($page), 'The confirmed codes do not lead to the key step.');
        $this->client->request('GET', '/');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount(self::getContainer(), 'admin'), 'A key set-up left at the key step left codes.');
        self::assertSame([], self::keyLabels('admin'), 'A key set-up left at the key step left a key.');
    }

    #[Test]
    public function IAM_18_ForcedSetUpWithKey(): void
    {
        $this->useHttps();
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $role = AccessFixture::role(self::getContainer(), 'Bootswart', []);
        $role->setSecondFactorRequired(true);
        AccessFixture::grant(self::getContainer(), self::store($role), $key, null);

        $page = $this->logIn(self::MEMBER_ADDRESS);
        self::assertSame(self::SETUP_PATH, $this->path(), 'The password does not lead to the set-up.');
        $page = $this->follow($page, self::FORCED_KEY);
        self::assertSame(0, $page->filter('input[type="password"]')->count(), 'The forced set-up of a key asks for the password.');

        $page = $this->passCodes($page);
        $this->submitKey($page, self::KEY_NAME, SecurityKeyFixture::create());
        self::assertSame([self::KEY_NAME], self::keyLabels($key), 'The forced set-up stored no key.');
        self::assertSame('/', $this->path(), 'The set-up with a key does not lead to the dashboard.');
        self::assertResponseStatusCodeSame(200);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The session is not logged in after the set-up with a key.');
    }

    /** Switches to an installation with an https APP_URL: a new kernel and client sending requests over HTTPS. */
    private function useHttps(): void
    {
        SecurityKeyFixture::useAppUrl();
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->setServerParameters(SecurityKeyFixture::HTTPS);
    }

    /** Opens the page, follows "Hinzufügen" of the keys and sends the password; returns the page it leads to. */
    private function startKeySetUp(string $password): Crawler
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        $page = $this->follow($page, self::ADD);

        $fields = $page->filter('input[type="password"]');
        self::assertCount(1, $fields, 'The key set-up does not ask for the password.');
        $form = $fields->closest('form');
        self::assertNotNull($form, 'The password field stands in no form.');

        return $this->submit($form->form(), [(string) $fields->attr('name') => $password]);
    }

    /** Follows the link or sends the form of the button with the label; returns the page it leads to. */
    private function follow(Crawler $page, string $label): Crawler
    {
        $links = $page->filter('a')->reduce(static fn(Crawler $link): bool => trim($link->text()) === $label);
        if ($links->count() > 0) {
            $this->client->click($links->first()->link());

            return LoginForm::followRedirects($this->client);
        }
        $buttons = self::buttons($page, $label);
        self::assertGreaterThan(0, $buttons->count(), 'The page offers no "' . $label . '".');
        $form = $buttons->first()->closest('form');
        self::assertNotNull($form, 'The button "' . $label . '" stands in no form.');

        return $this->submit($form->form());
    }

    /** Links and buttons with exactly the label. */
    private static function offers(Crawler $page, string $label): Crawler
    {
        return $page->filter('a, button, input[type="submit"]')->reduce(static fn(Crawler $node): bool => trim($node->text() ?: (string) $node->attr('value')) === $label);
    }

    /** Whether the page is the key step: the button that opens the browser's dialog to create a key. */
    private static function hasKeyStage(Crawler $page): bool
    {
        return $page->filter('[data-security-key-mode-value="create"][data-security-key-options-value]')->count() > 0;
    }

    /** On the key step: enters the name, answers the page's creation options with the key as the browser would and sends the form. */
    private function submitKey(Crawler $page, string $name, SecurityKeyFixture $key): Crawler
    {
        self::assertTrue(self::hasKeyStage($page), 'The set-up shows no key step.');
        $options = (string) $page->filter('[data-security-key-options-value]')->attr('data-security-key-options-value');

        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => trim($label->text()) === 'Name');
        self::assertCount(1, $labels, 'The key step has no field "Name".');
        $field = $page->filter('#' . $labels->attr('for'));
        self::assertCount(1, $field, 'The label "Name" belongs to no field.');
        $form = $field->closest('form');
        self::assertNotNull($form, 'The field "Name" stands in no form.');
        $answer = $form->filter('[data-security-key-target="response"]');
        self::assertCount(1, $answer, 'The form of the key has no field for the browser\'s answer.');

        return $this->submit($form->form(), [
            (string) $field->attr('name') => $name,
            (string) $answer->attr('name') => $key->registrationFor($options),
        ]);
    }

    /** Sends the removal of the key with the id with the password in its dialog on the page "Zweiter Faktor". */
    private function removeKeyWith(int $id, string $password): void
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        $forms = $page->filter(sprintf('form[action$="/system/second-factor/keys/%d/remove"]', $id));
        self::assertCount(1, $forms, 'The page offers no removal of the key.');
        $field = $forms->filter('input[type="password"]');
        self::assertCount(1, $field, 'The removal of the key does not ask for the password.');
        $this->submit($forms->form(), [(string) $field->attr('name') => $password]);
    }

    /** @return list<string> the names of the principal's stored keys, oldest first */
    private static function keyLabels(string $principal): array
    {
        return array_map(strval(...), self::connection()->fetchFirstColumn(
            'SELECT label FROM core__second_factor WHERE principal = ? AND kind = ? ORDER BY id',
            [$principal, SecurityKeyFixture::KIND],
        ));
    }

    /**
     * Logs in a member without a factor through the login form, or the administrator.
     *
     * @return array{string, string} the key of the account and its password
     */
    private function logInAccount(bool $administrator): array
    {
        if ($administrator) {
            $this->logInAdmin();

            return ['admin', AdminFixture::PASSWORD];
        }

        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $this->logIn(self::MEMBER_ADDRESS);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');

        return [$key, self::MEMBER_PASSWORD];
    }

    /** Opens the page, follows "Einrichten" and sends the password; returns the page it leads to. */
    private function startSetUp(string $password): Crawler
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Authenticator-App', self::text($page), 'The page does not list the authenticator app.');

        $links = $page->filter('a')->reduce(static fn(Crawler $link): bool => trim($link->text()) === 'Einrichten');
        if ($links->count() > 0) {
            $page = $this->client->click($links->first()->link());
        } else {
            $buttons = self::buttons($page, 'Einrichten');
            self::assertGreaterThan(0, $buttons->count(), 'The page offers no "Einrichten".');
            $form = $buttons->first()->closest('form');
            self::assertNotNull($form, 'The button "Einrichten" stands in no form.');
            $page = $this->submit($form->form());
        }

        $fields = $page->filter('input[type="password"]');
        self::assertCount(1, $fields, 'The set-up does not ask for the password.');
        $form = $fields->closest('form');
        self::assertNotNull($form, 'The password field stands in no form.');

        return $this->submit($form->form(), [(string) $fields->attr('name') => $password]);
    }

    /** On the page of the recovery codes: ticks "Ich habe die Codes gesichert" and goes on; returns the page of the app. */
    private function passCodes(Crawler $page): Crawler
    {
        self::assertCount(10, self::recoveryCodesOn($page), 'The set-up does not show ten recovery codes.');
        [$checkbox, $form] = self::savedCheckbox($page);
        $checkbox->tick();

        return $this->submit($form);
    }

    /** @return array{ChoiceFormField, Form} the checkbox "Ich habe die Codes gesichert" and its form */
    private static function savedCheckbox(Crawler $page): array
    {
        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => str_contains($label->text(), self::SAVED_LABEL));
        self::assertCount(1, $labels, 'The page has no checkbox "' . self::SAVED_LABEL . '".');
        $for = $labels->attr('for');
        $checkbox = $for !== null ? $page->filter('#' . $for) : $labels->filter('input[type="checkbox"]');
        self::assertCount(1, $checkbox, 'The label "' . self::SAVED_LABEL . '" belongs to no checkbox.');
        $formNode = $checkbox->closest('form');
        self::assertNotNull($formNode, 'The checkbox stands in no form.');
        $form = $formNode->form();
        $field = $form->get((string) $checkbox->attr('name'));
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return [$field, $form];
    }

    /** Sends the code in the field labelled exactly "Code"; returns the page it leads to. */
    private function submitCode(Crawler $page, string $code): Crawler
    {
        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => trim($label->text()) === 'Code');
        self::assertCount(1, $labels, 'The page has no field "Code".');
        $field = $page->filter('#' . $labels->attr('for'));
        self::assertCount(1, $field, 'The label "Code" belongs to no field.');
        $form = $field->closest('form');
        self::assertNotNull($form, 'The field "Code" stands in no form.');

        return $this->submit($form->form(), [(string) $field->attr('name') => $code]);
    }

    /** Sends the removal of the app with the password from the page "Zweiter Faktor". */
    private function removeWith(string $password): void
    {
        $page = $this->client->request('GET', self::PAGE);
        $forms = $page->filter('form')->reduce(static fn(Crawler $form): bool => $form->filter('input[type="password"]')->count() > 0
            && mb_stripos($form->text(), 'entfernen') !== false);
        self::assertCount(1, $forms, 'The page has no removal asking for the password.');
        $field = $forms->filter('input[type="password"]');
        $this->submit($forms->form(), [(string) $field->attr('name') => $password]);
    }

    /** The number of recovery codes left as the page shows it, in the shortest element naming the codes with a number. */
    private function codesLeftOnPage(): int
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        $texts = $page->filter('body *')->each(static fn(Crawler $node): string => trim($node->text()));
        $texts = array_filter($texts, static fn(string $text): bool => mb_stripos($text, 'Code') !== false && preg_match('/\d/', $text) === 1);
        self::assertNotSame([], $texts, 'The page shows no number of recovery codes.');
        usort($texts, static fn(string $a, string $b): int => mb_strlen($a) <=> mb_strlen($b));
        if (preg_match('/\d+/', $texts[0], $match) !== 1) {
            self::fail('The page shows no number of recovery codes.');
        }

        return (int) $match[0];
    }

    /** @param array<string, string> $values */
    private function submit(Form $form, array $values = []): Crawler
    {
        $this->client->submit($form, $values);

        return LoginForm::followRedirects($this->client);
    }

    /** @return list<string> the recovery codes the page shows */
    private static function recoveryCodesOn(Crawler $page): array
    {
        preg_match_all(self::RECOVERY_CODE_PATTERN, self::text($page), $matches);

        return $matches[0];
    }

    /** The secret the page shows as text, without spaces. */
    private static function secret(Crawler $page): string
    {
        if (preg_match(self::SECRET_PATTERN, self::text($page), $match) !== 1) {
            self::fail('The page does not show the secret as text in groups of four.');
        }

        return str_replace(' ', '', $match[0]);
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

    private static function buttons(Crawler $page, string $label): Crawler
    {
        return $page->filter('button, input[type="submit"]')->reduce(static fn(Crawler $button): bool => trim($button->text() ?: (string) $button->attr('value')) === $label);
    }

    private static function text(Crawler $page): string
    {
        return $page->filter('body')->text();
    }

    private function path(): string
    {
        return $this->client->getRequest()->getPathInfo();
    }
}
