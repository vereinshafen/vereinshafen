<?php

namespace Vereinshafen\Core\Tests\Validation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\GermanTexts;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** A refused field shows the German text of the translation key its form passed, in the form's own domain. */
final class RefusedInputTest extends ModuleTestCase
{
    use GermanTexts;

    /** @return iterable<string, array{string, string, string, string}> field, refused value, key, German text */
    public static function moduleKeys(): iterable
    {
        yield 'constraint message' => ['code', 'falsch', 'refused.code', 'Dieser Code ist nicht erlaubt.'];
        yield 'invalid message' => ['count', 'viele', 'refused.count', 'Gib eine ganze Zahl ein.'];
    }

    #[Test]
    #[DataProvider('moduleKeys')]
    public function MOD_30_ModuleKeyShowsGermanText(string $field, string $value, string $key, string $text): void
    {
        $client = self::alphaClient();

        $form = self::submitAlpha($client, [$field => $value]);

        self::assertStringContainsString($text, $form, sprintf('The refused field "%s" does not show the German text of its key.', $field));
        self::assertStringNotContainsString($key, $form, 'The page shows the key itself.');
        self::assertTextsAreGerman($client, 'alpha');
    }

    #[Test]
    public function MOD_30_FinishedTextStillShows(): void
    {
        $client = self::alphaClient();

        $form = self::submitAlpha($client, ['note' => 'alt']);

        self::assertStringContainsString('Diese Notiz ist nicht erlaubt.', $form, 'The finished text of the refused field is not shown unchanged.');
        self::assertTextsAreGerman($client, 'alpha');
    }

    #[Test]
    public function MOD_30_CoreKeyShowsGermanText(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $upload = $page->selectButton('Hochladen')->form();

        $client->enableProfiler();
        $page = $client->submit($upload);

        self::assertResponseStatusCodeSame(422);
        $form = $page->filter('form[action$="/system/modules/upload"]')->text();
        self::assertStringContainsString('Wähle ein ZIP-Archiv aus.', $form, 'The upload form sent without a file does not show the German text.');
        self::assertStringNotContainsString('module.upload.missing', $form, 'The page shows the key itself.');
        self::assertTextsAreGerman($client, 'core');
    }

    private static function alphaClient(): KernelBrowser
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        AdminFixture::logIn($client);

        return $client;
    }

    /**
     * Sends the form of /alpha/new with a name and the given values; answers the text of the refused form.
     *
     * @param array<string, string> $values
     */
    private static function submitAlpha(KernelBrowser $client, array $values): string
    {
        $page = $client->request('GET', '/alpha/new');
        self::assertResponseStatusCodeSame(200);
        $form = $page->selectButton('Speichern')->form();

        $client->enableProfiler();
        $page = $client->submit($form, ['name' => 'Boje'] + $values);

        self::assertResponseStatusCodeSame(422);

        return (string) $page->filter('input[name="name"]')->closest('form')?->text();
    }
}
