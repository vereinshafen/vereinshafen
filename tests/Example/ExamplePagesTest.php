<?php

namespace Vereinshafen\Core\Tests\Example;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\GermanTexts;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

#[SkipDatabaseRollback]
final class ExamplePagesTest extends ModuleTestCase
{
    use GermanTexts;

    #[Test]
    public function UI_01_ModuleTextsAreGerman(): void
    {
        self::install(on: ['example']);
        $client = self::createClient();
        $runner = self::getContainer()->get(MigrationRunner::class);
        self::assertInstanceOf(MigrationRunner::class, $runner);
        $runner->migrate('example');
        AdminFixture::logIn($client);

        // Without a note the list shows its empty state.
        $client->enableProfiler();
        $page = $client->request('GET', '/example');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('[data-list-row]'));
        self::assertTextsAreGerman($client, 'example');

        // With a note it shows its columns, and the page the message about saving.
        $field = $page->filter('[name="text"], [name$="[text]"]')->attr('name');
        self::assertNotNull($field);
        $client->submit($page->selectButton('Speichern')->form(), [$field => 'Steg streichen']);
        self::assertResponseRedirects('/example');
        $client->enableProfiler();
        $page = $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Steg streichen', $page->filter('[data-list-row]')->text());
        self::assertTextsAreGerman($client, 'example');
    }
}
