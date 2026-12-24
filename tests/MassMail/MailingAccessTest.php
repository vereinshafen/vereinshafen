<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;

final class MailingAccessTest extends MassMailTestCase
{
    private const string COMPONENT = '/_components/MassMail:Compose';
    private const string SETTINGS = '/mass-mail/settings';

    /** @param int $allowed the answer with the right */
    #[Test]
    #[DataProvider('addresses')]
    public function MASS_01_RightsAreChecked(string $path, int $allowed): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $draft = self::storeMailing('Sommerfest', state: MailingState::Draft);
        $sent = self::storeMailing('Ansegeln');
        $done = self::storeMailing('Absegeln', state: MailingState::Done);
        $path = strtr($path, ['{draft}' => (string) $draft->getId(), '{sent}' => (string) $sent->getId(), '{done}' => (string) $done->getId()]);
        $container = self::getContainer();
        $writer = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);

        $this->openAs(new TestPrincipal('member:1'), $path, (int) $draft->getId());
        self::assertResponseStatusCodeSame(403, 'without the right');
        self::assertSame(MailingState::Draft, self::mailingState($draft));

        // Shows as well that the refused request was a valid one.
        $this->openAs($writer, $path, (int) $draft->getId());
        self::assertResponseStatusCodeSame($allowed, 'with "mass_mail.send" alone');
    }

    /** @return iterable<string, array{string, int}> */
    public static function addresses(): iterable
    {
        yield 'list' => ['/mass-mail', 200];
        yield 'page of a mailing' => ['/mass-mail/{sent}', 200];
        yield 'compose page' => ['/mass-mail/new', 200];
        yield 'compose page of a draft' => ['/mass-mail/{draft}/edit', 200];
        yield 'component' => [self::COMPONENT, 200];
        yield 'sending' => ['/mass-mail/{draft}/send', 303];
        yield 'deletion' => ['/mass-mail/{draft}/delete', 303];
        yield 'stopping' => ['/mass-mail/{sent}/stop', 303];
        yield 'deletion of a sent one' => ['/mass-mail/{done}/remove', 303];
    }

    #[Test]
    public function ROLE_08_SettingsFollowModuleRight(): void
    {
        $container = self::getContainer();
        $mailing = self::storeMailing('Ansegeln');
        self::setMail(self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org')), MailState::Failed);
        self::service(MailingTracker::class)->align();
        $writer = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);
        $mailManager = new TestPrincipal('member:3');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart mit Mail', ['mass_mail.send', 'core.mail.manage']), $mailManager->key(), null);

        $this->getAs(new TestPrincipal('member:1'), '/mass-mail/settings');
        self::assertResponseStatusCodeSame(403, 'The settings page opens without a right.');
        $configurer = new TestPrincipal('member:4');
        AccessFixture::grant($container, AccessFixture::role($container, 'Einsteller', ['mass_mail.configure']), $configurer->key(), null);
        $this->getAs($configurer, '/mass-mail/settings');
        self::assertResponseStatusCodeSame(200, 'The settings page does not open with "mass_mail.configure".');

        $failedLink = sprintf('a[href="%s"]', '/system/mail/failed');
        $page = $this->getAs($writer, '/mass-mail/' . $mailing->getId());
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter($failedLink), 'The link to the failed mails shows without "E-Mail verwalten".');
        $page = $this->getAs($mailManager, '/mass-mail/' . $mailing->getId());
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter($failedLink), 'The link to the failed mails does not show with "E-Mail verwalten".');
    }

    #[Test]
    public function MASS_10_SettingsNeedTheirRight(): void
    {
        $container = self::getContainer();
        $settingsLink = sprintf('#sidebar-menu a[href="%s"]', self::SETTINGS);
        $writer = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);
        $configurer = new TestPrincipal('member:3');
        AccessFixture::grant($container, AccessFixture::role($container, 'Einsteller', ['mass_mail.configure']), $configurer->key(), null);

        $this->getAs($writer, self::SETTINGS);
        self::assertResponseStatusCodeSame(403, 'The settings page opens with "mass_mail.send" alone.');
        $page = $this->getAs($writer, '/mass-mail');
        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThan(0, $page->filter('#sidebar-menu')->count(), 'The page shows no menu.');
        self::assertCount(0, $page->filter($settingsLink), 'The menu links to the settings with "mass_mail.send" alone.');

        $page = $this->getAs($configurer, self::SETTINGS);
        self::assertResponseStatusCodeSame(200, 'The settings page does not open with "mass_mail.configure" alone.');
        $links = $page->filter($settingsLink);
        self::assertCount(1, $links, 'The menu does not link to the settings once with "mass_mail.configure" alone.');
        self::assertSame('Einstellungen', trim($links->text()));

        $form = $page->selectButton('Speichern')->form(['keep_days' => '30']);
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $configurer->during($this->client, fn() => $this->client->submit($form));
        self::assertResponseRedirects();
        $page = $this->getAs($configurer, self::SETTINGS);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('30', $page->filter('[name="keep_days"]')->attr('value'), 'Saving does not change the period.');
    }

    /** Opens the address with this account and returns the page. */
    private function getAs(TestPrincipal $principal, string $path): Crawler
    {
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $page = null;
        $principal->during($this->client, function () use ($path, &$page): void {
            $page = $this->client->request('GET', $path);
        });
        self::assertInstanceOf(Crawler::class, $page);

        return $page;
    }

    /** Opens the address with this account; what is posted comes from the page of the draft or of the mailing as the administrator sees it. */
    private function openAs(TestPrincipal $principal, string $path, int $draft): void
    {
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $request = fn(): Crawler => $this->client->request('GET', $path);
        if ($path === self::COMPONENT) {
            $props = $this->draftPage($draft)->filter('[data-live-name-value="MassMail:Compose"]')->attr('data-live-props-value');
            self::assertNotNull($props);
            $request = fn(): Crawler => $this->client->request('POST', $path, ['data' => sprintf('{"props":%s}', $props)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        } elseif (preg_match('~/(send|delete)$~', $path) === 1) {
            $form = $this->draftPage($draft)->filter(sprintf('form[action="%s"]', $path))->form();
            $request = fn(): Crawler => $this->client->submit($form);
        } elseif (preg_match('~^(.+)/(stop|remove)$~', $path, $parts) === 1) {
            $page = $this->client->request('GET', $parts[1]);
            self::assertResponseStatusCodeSame(200);
            $form = $page->filter(sprintf('form[action="%s"]', $path))->form();
            $request = fn(): Crawler => $this->client->submit($form);
        }

        $principal->during($this->client, $request);
    }

    private function draftPage(int $draft): Crawler
    {
        $page = $this->client->request('GET', sprintf('/mass-mail/%d/edit', $draft));
        self::assertResponseStatusCodeSame(200);

        return $page;
    }
}
