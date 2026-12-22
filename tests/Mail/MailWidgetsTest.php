<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class MailWidgetsTest extends ModuleTestCase
{
    private const string FAILED = '[data-dashboard="cards"] #dashboard-failed-mails';
    private const string WAITING = '[data-dashboard="cards"] #dashboard-waiting-mails';

    #[Test]
    public function MAIL_09_FailedMails(): void
    {
        $client = self::client();
        self::addWidget($client, 'core.failed_mails');
        self::assertZero(self::card($client, self::FAILED));

        self::storeMail('anna@example.org', MailState::Failed);
        self::storeMail('bert@example.org', MailState::Failed);
        self::storeMail('cora@example.org', MailState::Sending, MailMessage::STUCK_SECONDS + 60);
        self::storeMail('dora@example.org', MailState::Queued);
        self::storeMail('emil@example.org', MailState::Sent);
        self::storeMail('fiete@example.org', MailState::Sending, 60);

        $card = self::card($client, self::FAILED);
        self::assertSame(['3'], self::numbers($card), 'The card does not count the failed and the stuck mails only.');
        self::assertSame('/system/mail/failed', $card->filter('a')->last()->attr('href'), 'The card does not lead to the failed mails.');
    }

    #[Test]
    public function MAIL_09_OnlyAddedAndWithRight(): void
    {
        self::assertOnlyAddedAndWithRight('core.failed_mails', 'Fehlgeschlagene Mails', '#dashboard-failed-mails');
    }

    #[Test]
    public function MAIL_10_WaitingMails(): void
    {
        $client = self::client();
        self::addWidget($client, 'core.waiting_mails');
        self::assertZero(self::card($client, self::WAITING));

        self::storeMail('anna@example.org', MailState::Queued);
        self::storeMail('bert@example.org', MailState::Queued);
        self::storeMail('cora@example.org', MailState::Sending, 60);
        self::storeMail('dora@example.org', MailState::Failed);
        self::storeMail('emil@example.org', MailState::Sent);
        self::storeMail('fiete@example.org', MailState::Sending, MailMessage::STUCK_SECONDS + 60);

        $card = self::card($client, self::WAITING);
        self::assertSame(['3'], self::numbers($card), 'The card does not count the queued mails and those being sent only.');
        self::assertSame('/system/mail', $card->filter('a')->last()->attr('href'), 'The card does not lead to the mail list.');
    }

    #[Test]
    public function MAIL_10_OnlyAddedAndWithRight(): void
    {
        self::assertOnlyAddedAndWithRight('core.waiting_mails', 'Wartende Mails', '#dashboard-waiting-mails');
    }

    /** Not shown before it is added, offered with the label to a mail manager and shown after adding, neither offered nor shown without the right. */
    private static function assertOnlyAddedAndWithRight(string $key, string $label, string $id): void
    {
        $client = self::client();
        $container = self::getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Mailverwaltung', ['core.mail.manage']), 'member:1', null);
        $manager = new TestPrincipal('member:1');
        $without = new TestPrincipal('member:2');

        $manager->during($client, static fn() => $client->request('GET', '/'));
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $client->getCrawler()->filter($id), 'The widget is shown before it is added.');
        $manager->during($client, static fn() => $client->request('GET', '/?edit=1'));
        $offered = $client->getCrawler()->filter(sprintf('select[name="widget"] option[value="%s"]', $key));
        self::assertCount(1, $offered, 'The widget is not offered to whoever may manage mail.');
        self::assertSame($label, trim($offered->text()));
        self::addWidget($client, $key, $manager);
        $manager->during($client, static fn() => $client->request('GET', '/'));
        self::assertCount(1, $client->getCrawler()->filter($id), 'The added widget is not shown.');

        $without->during($client, static fn() => $client->request('GET', '/?edit=1'));
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $client->getCrawler()->filter(sprintf('select[name="widget"] option[value="%s"]', $key)), 'The widget is offered without the right.');
        self::assertCount(0, $client->getCrawler()->filter($id), 'The widget is shown without the right.');
        $without->during($client, static fn() => $client->request('GET', '/'));
        self::assertCount(0, $client->getCrawler()->filter($id), 'The widget is shown without the right.');
    }

    private static function client(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        AdminFixture::logIn($client);

        return $client;
    }

    /** Adds the widget in the editing view of the dashboard, as the account or else as the administrator. */
    private static function addWidget(KernelBrowser $client, string $key, ?TestPrincipal $principal = null): void
    {
        $as = static fn(callable $request) => $principal === null ? $request() : $principal->during($client, $request);
        $as(static fn() => $client->request('GET', '/?edit=1'));
        self::assertResponseStatusCodeSame(200);
        $editing = $client->getCrawler();
        self::assertCount(1, $editing->filter(sprintf('select[name="widget"] option[value="%s"]', $key)), sprintf('"%s" is not offered.', $key));
        $form = $editing->filter('form[action$="/dashboard/widgets/add"]')->form();
        $as(static fn() => $client->submit($form, ['widget' => $key]));
        self::assertResponseRedirects('/?edit=1');
    }

    /** The card on the dashboard of the administrator. */
    private static function card(KernelBrowser $client, string $selector): Crawler
    {
        $card = $client->request('GET', '/')->filter($selector);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $card, 'The added card is not shown once.');

        return $card;
    }

    /** The card is shown and says there is none. */
    private static function assertZero(Crawler $card): void
    {
        $numbers = self::numbers($card);
        self::assertTrue($numbers === ['0'] || ($numbers === [] && str_contains($card->text(), 'Keine')), 'The card does not show the zero case.');
    }

    /** @return list<string> the numbers in the headline of the card */
    private static function numbers(Crawler $card): array
    {
        preg_match_all('/\d+/', $card->filter('.fw-medium')->text(), $matches);

        return $matches[0];
    }

    /**
     * A mail in the outbox in this state.
     *
     * @param int $claimedSecondsAgo for a mail being sent: when its delivery began
     */
    private static function storeMail(string $address, MailState $state, int $claimedSecondsAgo = 0): void
    {
        $id = self::service(MailService::class)->send(new MailAddress($address), 'Moin', 'Hallo');
        self::connection()->update(
            'core__mail_message',
            ['state' => $state->value, 'claimed_at' => $state === MailState::Sending ? gmdate('Y-m-d H:i:s', time() - $claimedSecondsAgo) : null],
            ['id' => $id],
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
