<?php

namespace Vereinshafen\Core\Tests\Backup;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

/**
 * While a backup runs, the page shows an element with data-controller
 * "step-run" holding a form; submitting it does the next step and leads back
 * to the page, which repeats this until the element is gone.
 */
final class BackupPagesTest extends BackupFixture
{
    private const string RIGHT = 'core.backup';

    private const string PAGE = '/system/backup';

    /** More calls than any backup of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 200;

    #[Test]
    public function HOST_13_BackupInBrowser(): void
    {
        $holder = self::principal('member:1', [self::RIGHT]);

        $start = $this->as($holder, fn(): Crawler => $this->client->request('GET', '/'));
        self::assertResponseStatusCodeSame(200);
        $menu = $start->filter(sprintf('a[href$="%s"]', self::PAGE));
        self::assertGreaterThan(0, $menu->count(), 'The menu has no entry for the backup page.');
        self::assertStringContainsString('Sicherung', $menu->first()->text());

        $page = $this->as($holder, fn(): Crawler => $this->client->request('GET', self::PAGE));
        self::assertResponseStatusCodeSame(200);
        $form = $page->selectButton('Sicherung erstellen')->form();
        $this->as($holder, fn(): Crawler => $this->client->submit($form));
        self::assertResponseRedirects(self::PAGE, 303);
        $page = $this->as($holder, fn(): Crawler => LoginForm::followRedirects($this->client));

        for ($calls = 0; ($run = $page->filter('[data-controller~="step-run"] form'))->count() > 0; ++$calls) {
            self::assertLessThan(self::MAX_CALLS, $calls, 'The backup does not end.');
            $this->as($holder, fn(): Crawler => $this->client->submit($run->form()));
            self::assertResponseRedirects(self::PAGE, 303);
            $page = $this->as($holder, fn(): Crawler => LoginForm::followRedirects($this->client));
        }

        $archives = glob(self::dataDir() . '/backups/*') ?: [];
        self::assertCount(1, $archives, 'Not exactly one finished archive in the backups folder: ' . implode(', ', $archives));
        $name = basename($archives[0]);
        self::assertMatchesRegularExpression('/^vereinshafen-backup-\d{8}-\d{6}\.tar\.gz$/', $name);
        self::assertSame('manifest.json', BackupFixture::names($archives[0])[0] ?? null, 'The archive is not complete.');

        $row = self::archiveRow($page, $name);
        $modified = (new DateTimeImmutable('@' . filemtime($archives[0])))->setTimezone(new DateTimeZone('Europe/Berlin'));
        self::assertStringContainsString($modified->format('d.m.Y'), $row->text(), 'The archive is not listed with its date.');
        self::assertMatchesRegularExpression('/\d\s*(B|Byte|KB|kB|KiB|MB|MiB)\b/', $row->text(), 'The archive is not listed with its size.');
    }

    /** @return iterable<string, array{string, int}> */
    public static function downloads(): iterable
    {
        yield 'with right' => ['with right', 200];
        yield 'without right' => ['without right', 403];
        yield '.. name' => ['.. name', 404];
    }

    #[Test]
    #[DataProvider('downloads')]
    public function HOST_13_DownloadNeedsTheRight(string $case, int $status): void
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('vereinshafen:backup:create'));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $archives = glob(self::dataDir() . '/backups/*.tar.gz') ?: [];
        self::assertCount(1, $archives);
        $name = basename($archives[0]);

        $holder = self::principal('member:1', [self::RIGHT]);
        $page = $this->as($holder, fn(): Crawler => $this->client->request('GET', self::PAGE));
        self::assertResponseStatusCodeSame(200);
        $link = self::archiveRow($page, $name)->filter('a[href]');
        self::assertGreaterThan(0, $link->count(), 'The archive has no download link.');
        $href = (string) $link->first()->attr('href');
        self::assertStringContainsString($name, $href);

        $principal = match ($case) {
            'without right' => self::principal('member:2', ['core.roles.manage']),
            default => $holder,
        };
        if ($case === 'without right') {
            $this->as($principal, fn(): Crawler => $this->client->request('GET', self::PAGE));
            self::assertResponseStatusCodeSame(403);
        }
        if ($case === '.. name') {
            $href = str_replace($name, rawurlencode('../modules.json'), $href);
        }

        $this->as($principal, fn(): Crawler => $this->client->request('GET', $href));
        self::assertResponseStatusCodeSame($status);
        $content = (string) $this->client->getInternalResponse()->getContent();
        if ($status === 200) {
            self::assertMatchesRegularExpression('/^attachment\b/', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
            self::assertSame(file_get_contents($archives[0]), $content, 'The download is not the archive.');

            return;
        }
        self::assertNotSame(file_get_contents($archives[0]), $content);
        self::assertStringNotContainsString((string) file_get_contents(self::dataDir() . '/modules.json'), $content);
    }

    /**
     * Makes a request of the client, logged in as the administrator, as this account.
     *
     * @param callable(): Crawler $request
     */
    private function as(TestPrincipal $principal, callable $request): Crawler
    {
        $page = null;
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $principal->during($this->client, function () use ($request, &$page): void {
            $page = $request();
        });
        self::assertInstanceOf(Crawler::class, $page);

        return $page;
    }

    /** The innermost element of the list that names the archive. */
    private static function archiveRow(Crawler $page, string $name): Crawler
    {
        $rows = $page->filter('[data-list-row], tr, li')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name));
        self::assertGreaterThan(0, $rows->count(), sprintf('The archive %s is not listed.', $name));

        return $rows->last();
    }
}
