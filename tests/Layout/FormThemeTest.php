<?php

namespace Vereinshafen\Tests\Layout;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class FormThemeTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string REFUSED = 'Das hat nicht geklappt. Bitte prüfe die markierten Felder.';

    /**
     * Each case: a closure that prepares the page and gives its address, the form name, the values sent and the
     * field refused.
     *
     * @return iterable<string, array{Closure(): string, string, array<string, string>, string}>
     */
    public static function refusedForms(): iterable
    {
        yield 'form() of a module' => [
            static fn (): string => '/fixture/form',
            'note',
            ['note[text]' => ''],
            '#note_text'
        ];
        yield 'form_start on the page of a user' => [
            static fn (): string => '/users/' . self::createUser('kassenwart@example.org', false, self::PASSWORD)
                ->getId(),
            'user',
            ['user[email]' => 'keine Adresse'],
            '#user_email'
        ];
        yield 'page of a role' => [
            static function (): string {
                self::createRole('Vorstand', ['app.users']);

                return '/settings/roles/' . self::createRole('Kasse', ['app.users'])->getId();
            },
            'role',
            ['role[name]' => 'Vorstand'],
            '#role_name'
        ];
    }

    /**
     * @param Closure(): string     $page
     * @param array<string, string> $values
     */
    #[DataProvider('refusedForms')]
    public function testUI_13_MessageAboveFields(Closure $page, string $name, array $values, string $field): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();
        $form = $client->request('GET', $page())
            ->filter('form[name="' . $name . '"]')
            ->selectButton('Speichern')
            ->form();

        $crawler = $client->submit($form, $values);

        self::assertResponseStatusCodeSame(422);
        $alerts = $crawler->filter('form[name="' . $name . '"] > .alert-danger:first-child');
        self::assertSame([self::REFUSED], $alerts->each(static fn ($alert): string => $alert->text()));
        self::assertCount(1, $crawler->filter('.alert-danger'), 'A message stands outside the form.');
        self::assertSame(1, substr_count($crawler->filter('body')->text(), self::REFUSED));
        self::assertSelectorExists($field . '.is-invalid ~ .invalid-feedback');
    }

    /**
     * Each case: a closure that prepares the page and gives its address, the form name and the values sent.
     *
     * @return iterable<string, array{Closure(): string, string, array<string, string>}>
     */
    public static function forgedForms(): iterable
    {
        yield 'form() of a module' => [static fn (): string => '/fixture/form', 'note', ['note[text]' => 'Notiz']];
        yield 'page of a user' => [
            static fn (): string => '/users/' . self::createUser('kassenwart@example.org', false, self::PASSWORD)
                ->getId(),
            'user',
            ['user[email]' => 'kasse@example.org']
        ];
    }

    /**
     * @param Closure(): string     $page
     * @param array<string, string> $values
     */
    #[DataProvider('forgedForms')]
    public function testUI_13_MessageWithoutFieldInstead(Closure $page, string $name, array $values): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();
        $form = $client->request('GET', $page())
            ->filter('form[name="' . $name . '"]')
            ->selectButton('Speichern')
            ->form();
        // No page before: the request carries no Referer of the page either.
        $client->getHistory()->clear();

        $crawler = $client->submit($form, $values, ['HTTP_ORIGIN' => 'https://evil.example']);

        $message = 'Die Anfrage wurde abgelehnt. Lade die Seite neu und versuch es noch einmal.';
        self::assertSelectorTextContains('form[name="' . $name . '"]', $message);
        self::assertSame(1, substr_count($crawler->filter('body')->text(), $message));
        self::assertStringNotContainsString(self::REFUSED, $crawler->filter('body')->text());
    }
}
