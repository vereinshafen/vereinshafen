<?php

namespace Vereinshafen\Core\Tests\Example;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Translation\DataCollector\TranslationDataCollector;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\VarDumper\Cloner\Data;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

#[SkipDatabaseRollback]
final class ExamplePagesTest extends ModuleTestCase
{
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
        self::assertTextsAreGerman($client);

        // With a note it shows its columns, and the page the message about saving.
        $field = $page->filter('[name="text"], [name$="[text]"]')->attr('name');
        self::assertNotNull($field);
        $client->submit($page->selectButton('Speichern')->form(), [$field => 'Steg streichen']);
        self::assertResponseRedirects('/example');
        $client->enableProfiler();
        $page = $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Steg streichen', $page->filter('[data-list-row]')->text());
        self::assertTextsAreGerman($client);
    }

    /** Every text of the last page, also the module's own, comes from a German file. */
    private static function assertTextsAreGerman(KernelBrowser $client): void
    {
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('translation');
        self::assertInstanceOf(TranslationDataCollector::class, $collector);
        $messages = $collector->getMessages();
        $messages = $messages instanceof Data ? $messages->getValue(true) : $messages;
        self::assertIsArray($messages);

        self::assertContains('example', array_column($messages, 'domain'), 'The page shows no text of the module.');
        $wrong = array_filter(
            $messages,
            static fn(array $message): bool => $message['state'] !== DataCollectorTranslator::MESSAGE_DEFINED || $message['locale'] !== 'de'
        );
        self::assertSame([], array_column($wrong, 'id'), 'Missing or fallback messages.');
    }
}
