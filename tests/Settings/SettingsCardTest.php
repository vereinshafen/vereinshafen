<?php

namespace Vereinshafen\Core\Tests\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\CsrfTokens;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Fixture\Careless\CarelessCard;

/** The core renders the form of every settings card and checks its token before the card saves (SEC-09). */
final class SettingsCardTest extends LoginTestCase
{
    private const string PAGE = '/system/settings';
    private const string MEMBERS_CARD = 'members.self_service';

    protected static function modules(): array
    {
        return ['members', 'login', 'careless'];
    }

    #[Test]
    public function SEC_09_CardSavesWithToken(): void
    {
        $this->logInAdmin();
        [$box, $form] = self::settingsSwitch($this->client->request('GET', self::PAGE), self::SELF_SERVICE_LABEL);
        self::assertFalse($box->hasValue(), 'The switch "' . self::SELF_SERVICE_LABEL . '" is on before the test.');
        self::assertSame('post', strtolower($form->getMethod()));
        $values = $form->getValues();
        self::assertSame(self::MEMBERS_CARD, $values['_card'] ?? null, 'The form of the card does not name its card.');
        self::assertNotSame('', $values['_token'] ?? '', 'The form of the card carries no token.');

        $box->tick();
        $this->client->submit($form);
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode(), 'The card was not saved with the token of its form.');

        [$box] = self::settingsSwitch($this->client->request('GET', self::PAGE), self::SELF_SERVICE_LABEL);
        self::assertTrue($box->hasValue(), 'The switch "' . self::SELF_SERVICE_LABEL . '" was not saved.');
    }

    /** @return iterable<string, array{string}> the token sent: none, a wrong one or that of the members card */
    public static function invalidTokens(): iterable
    {
        yield 'no token' => ['none'];
        yield 'a wrong token' => ['wrong'];
        yield 'the token of the members card' => ['members'];
    }

    #[Test]
    #[DataProvider('invalidTokens')]
    public function SEC_09_CardWithoutValidTokenRefused(string $token): void
    {
        $this->logInAdmin();
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter('#careless-card'), 'The administrator is not offered the card of careless.');

        $values = ['_card' => CarelessCard::KEY, 'careless_note' => 'Ohne Token'];
        if ($token === 'wrong') {
            $values['_token'] = 'not-the-token-of-the-card';
        } elseif ($token === 'members') {
            $values['_token'] = CsrfTokens::of($this->client, 'settings-' . self::MEMBERS_CARD, self::PAGE);
        }

        CarelessCard::$handled = 0;
        $this->client->request('POST', self::PAGE, $values);
        self::assertResponseStatusCodeSame(403, 'A card is reached without its own valid token.');
        self::assertSame(0, CarelessCard::$handled, 'The card saved without its own valid token.');
    }
}
