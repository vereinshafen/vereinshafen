<?php

namespace Vereinshafen\Core\Tests\Interface;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Translation\DataCollector\TranslationDataCollector;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\VarDumper\Cloner\Data;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSender;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Settings\Settings;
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
        yield 'mails' => ['/system/mail', 'logged in, one failed mail', 200];
        yield 'failed mails' => ['/system/mail/failed', 'logged in, one failed mail', 200];
        yield 'mail settings' => ['/system/mail/settings', 'logged in, mail settings', 200];
        yield 'mail templates' => ['/system/mail/templates', 'logged in', 200];
        yield 'mail template' => ['/system/mail/templates/core.test', 'logged in', 200];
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
            'logged in', 'logged in, one failed mail', 'logged in, mail settings' => AdminFixture::logIn($client),
            'logged in, one area' => [AdminFixture::logIn($client), AccessFixture::area($client->getContainer(), 'Jugend')],
            default => self::fail(sprintf('Unknown state "%s".', $state)),
        };
        if ($state === 'logged in, one failed mail') {
            self::addFailedMail();
        }
        if ($state === 'logged in, mail settings') {
            self::saveMailSettings();
        }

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

    #[Test]
    public function UI_01_LoginHeadingShowsClubName(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);
        $settings = self::getContainer()->get(Settings::class);
        self::assertInstanceOf(Settings::class, $settings);
        $settings->set('club.name', 'Testverein');

        $page = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $heading = trim($page->filter('h1')->text());
        self::assertSame('Testverein anmelden', $heading);
        self::assertStringNotContainsString('%', $heading);
    }

    /** Without mail settings every mail fails. */
    private static function addFailedMail(): void
    {
        $service = self::getContainer()->get(MailService::class);
        self::assertInstanceOf(MailService::class, $service);
        $sender = self::getContainer()->get(MailSender::class);
        self::assertInstanceOf(MailSender::class, $sender);

        self::assertSame(MailState::Failed, $sender->deliver($service->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo')));
    }

    /** The test mail is offered once settings are stored. */
    private static function saveMailSettings(): void
    {
        $store = self::getContainer()->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);

        $store->save(new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Segelverein'), false);
    }
}
