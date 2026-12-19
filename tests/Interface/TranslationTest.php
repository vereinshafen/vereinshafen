<?php

namespace Vereinshafen\Core\Tests\Interface;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Translation\DataCollector\TranslationDataCollector;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\VarDumper\Cloner\Data;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class TranslationTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function pages(): iterable
    {
        yield 'login' => ['/login', 'admin exists', 200];
        yield 'setup' => ['/setup', 'no admin', 200];
        yield 'dashboard' => ['/', 'logged in', 200];
        yield 'not found' => ['/diese-seite-gibt-es-nicht', 'logged in', 404];
        yield 'password' => ['/system/password', 'logged in', 200];
        yield 'areas' => ['/system/areas', 'logged in, one area', 200];
        yield 'roles' => ['/system/roles/new', 'logged in', 200];
        yield 'modules' => ['/system/modules', 'logged in', 200];
    }

    #[Test]
    #[DataProvider('pages')]
    public function UI_01_PagesUseTheGermanCatalogue(string $path, string $state, int $status): void
    {
        // Without debug, so the not-found page is the application's own page.
        $client = self::createClient(['debug' => false]);
        match ($state) {
            'no admin' => AdminFixture::withoutAdmin($client),
            'admin exists' => AdminFixture::create($client),
            'logged in' => AdminFixture::logIn($client),
            'logged in, one area' => [AdminFixture::logIn($client), AccessFixture::area($client->getContainer(), 'Jugend')],
            default => self::fail(sprintf('Unknown state "%s".', $state)),
        };

        $client->enableProfiler();
        $page = $client->request('GET', $path);
        self::assertResponseStatusCodeSame($status);
        self::assertSame('de', $page->filter('html')->attr('lang'));

        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile, 'The profiler is not available in the test environment.');
        $collector = $profile->getCollector('translation');
        self::assertInstanceOf(TranslationDataCollector::class, $collector);

        $messages = $collector->getMessages();
        $messages = $messages instanceof Data ? $messages->getValue(true) : $messages;
        self::assertIsArray($messages);
        self::assertNotEmpty($messages, 'The page shows no text from the catalogue.');

        $wrong = [];
        foreach ($messages as $message) {
            if ($message['state'] !== DataCollectorTranslator::MESSAGE_DEFINED) {
                $wrong[] = sprintf('%s (%s, %s)', $message['id'], $message['domain'], $message['locale']);
            }
        }
        self::assertSame([], $wrong, 'Missing or fallback messages.');
        self::assertSame(0, $collector->getCountMissings());
        self::assertSame(0, $collector->getCountFallbacks());
    }
}
