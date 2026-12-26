<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\MassMail\AttachmentRefusal;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingAttachments;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MassMailModule;
use Vereinshafen\MassMail\RefusedAttachment;
use Vereinshafen\MassMail\SendResult;

final class MailingAttachmentsTest extends MassMailTestCase
{
    use InteractsWithLiveComponents;

    /** Below the limit per file of any server, and five of them below the limit of a mailing, but not six. */
    private const int LARGE = 1_900_000;

    #[Test]
    public function MASS_06_EveryRecipientGetsTheFiles(): void
    {
        self::saveMailSettings();
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        self::storeAddressee('Bert', 'Brandt', 'bert@example.org');
        $mailing = self::storeMailing(state: MailingState::Draft);
        $files = ['Einladung.txt' => "Moin,\nbis Sonnabend!\n", 'Törnplan.bin' => random_bytes(3000)];
        $paths = array_map(self::file(...), array_keys($files), $files);
        self::assertSame([], self::service(MailingAttachments::class)->attach((int) $mailing->getId(), $paths));

        self::assertSame(SendResult::Sent, self::service(MailingService::class)->send((int) $mailing->getId()));
        self::runCron();

        self::assertEqualsCanonicalizing(['anna@example.org', 'bert@example.org'], self::sentTo());
        self::assertSame([$files, $files], self::mailServer()->files);
    }

    #[Test]
    public function MASS_06_NothingIsAddedAfterSending(): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $mailing = self::storeMailing(state: MailingState::Draft);
        $attachments = self::service(MailingAttachments::class);
        self::assertSame([], $attachments->attach((int) $mailing->getId(), [self::file('Einladung.txt', 'Moin')]));
        self::assertSame(SendResult::Sent, self::service(MailingService::class)->send((int) $mailing->getId()));

        $refused = $attachments->attach((int) $mailing->getId(), [self::file('Nachtrag.txt', 'Zu spät')]);

        self::assertEquals([new RefusedAttachment('Nachtrag.txt', AttachmentRefusal::NotADraft)], $refused);
        self::assertSame(['Einladung.txt'], self::attachedTo($mailing));
        self::assertStorageHolds('Einladung.txt');
    }

    #[Test]
    public function MASS_06_UploadSavesTheDraft(): void
    {
        $compose = $this->compose();
        $compose->set('mailing.body', 'Wir treffen uns');
        $page = $compose->call('upload', [], ['attachments' => [self::upload('Einladung.txt', 'Moin')]])->render()->crawler();
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Einladung.txt'], self::shownAttachments($page));
        $draft = self::stored(Mailing::class, []);
        self::assertSame(MailingState::Draft, $draft->getState());
        self::assertSame(['', 'Wir treffen uns'], [$draft->getSubject(), $draft->getBody()]);

        $compose->set('mailing.subject', 'Sommerfest');
        $page = $compose->call('upload', [], ['attachments' => [self::upload('Anfahrt.txt', 'Am Steg')]])->render()->crawler();
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Einladung.txt', 'Anfahrt.txt'], self::shownAttachments($page));
        $same = self::stored(Mailing::class, []);
        self::assertSame([$draft->getId(), 'Sommerfest', 'Wir treffen uns'], [$same->getId(), $same->getSubject(), $same->getBody()]);
        self::assertSame(['Einladung.txt', 'Anfahrt.txt'], self::attachedTo($draft));

        $file = (int) $page->filter('[data-attachment]')->first()->attr('data-attachment');
        $page = $compose->call('detach', ['file' => $file])->render()->crawler();
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Anfahrt.txt'], self::shownAttachments($page));
        self::assertSame(['Anfahrt.txt'], self::attachedTo($draft));
        self::assertStorageHolds('Anfahrt.txt');

        // The draft without a subject has a name in the list and opens from there.
        self::connection()->update('mass_mail__mailing', ['subject' => ''], ['id' => $draft->getId()]);
        $container = self::getContainer();
        $writer = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);
        $list = $this->openAs($writer, '/mass-mail');
        self::assertSame(sprintf('/mass-mail/%d/edit', $draft->getId()), $list->selectLink('(ohne Betreff)')->attr('href'));
        $this->openAs($writer, sprintf('/mass-mail/%d/edit', $draft->getId()));
        self::assertResponseStatusCodeSame(200);
    }

    /** @return iterable<string, array{array<string, int|null>, string}> name => size in bytes, null for a file the server cut off; the name that is refused */
    public static function refusedFiles(): iterable
    {
        $files = static fn(int $count, int $size): array => array_fill_keys(array_map(static fn(int $number): string => sprintf('Datei-%02d.bin', $number), range(1, $count)), $size);
        yield 'over 10 MB together' => [[...$files(6, self::LARGE), 'klein.bin' => 10], 'Datei-06.bin'];
        yield 'the eleventh' => [$files(11, 10), 'Datei-11.bin'];
        yield 'empty' => [['leer.bin' => 0, 'klein.bin' => 10], 'leer.bin'];
        yield 'over the limit of the server' => [['riesig.bin' => null, 'klein.bin' => 10], 'riesig.bin'];
    }

    /** @param array<string, int|null> $files */
    #[Test]
    #[DataProvider('refusedFiles')]
    public function MASS_06_RefusedFilesAreNamed(array $files, string $refused): void
    {
        $uploads = [];
        foreach ($files as $name => $size) {
            $uploads[] = $size === null
                ? new UploadedFile('', $name, 'application/octet-stream', UPLOAD_ERR_INI_SIZE, true)
                : self::upload($name, str_repeat('x', $size));
        }
        $fitting = array_values(array_diff(array_keys($files), [$refused]));

        $page = $this->compose()->call('upload', [], ['attachments' => $uploads])->render()->crawler();

        self::assertSame($fitting, self::shownAttachments($page));
        self::assertSame($fitting, self::attachedTo(self::stored(Mailing::class, [])));
        self::assertStorageHolds(...$fitting);
        $alerts = implode(' ', $page->filter('.alert-danger')->each(static fn(Crawler $alert): string => $alert->text()));
        self::assertStringContainsString($refused, $alerts);
        foreach ($fitting as $name) {
            self::assertStringNotContainsString($name, $alerts);
        }
    }

    #[Test]
    public function MASS_06_DownloadNeedsTheRight(): void
    {
        $mailing = self::storeMailing('Sommerfest', state: MailingState::Draft);
        $content = random_bytes(3000);
        $attachments = self::service(MailingAttachments::class);
        self::assertSame([], $attachments->attach((int) $mailing->getId(), [self::file('Einladung.bin', $content)]));
        [$file] = $attachments->of((int) $mailing->getId());
        self::connection()->update('mass_mail__mailing', ['state' => MailingState::Done->value], ['id' => $mailing->getId()]);
        $other = self::storeMailing('Ansegeln', state: MailingState::Done);
        $path = sprintf('/mass-mail/%d/attachments/%d', $mailing->getId(), $file->getId());
        $container = self::getContainer();
        $writer = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);

        $page = $this->openAs($writer, '/mass-mail/' . $mailing->getId());
        self::assertResponseStatusCodeSame(200);
        self::assertSame($path, $page->selectLink('Einladung.bin')->attr('href'));
        $this->openAs($writer, $path);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($content, $this->client->getInternalResponse()->getContent());
        self::assertStringStartsWith('attachment;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $this->openAs(new TestPrincipal('member:1'), $path);
        self::assertResponseStatusCodeSame(403, 'without the right');
        $this->openAs($writer, sprintf('/mass-mail/%d/attachments/%d', $other->getId(), $file->getId()));
        self::assertResponseStatusCodeSame(404, 'under another mass mail');
    }

    /** @return iterable<string, array{bool}> whether all paths are those of files */
    public static function attachmentPaths(): iterable
    {
        yield 'the paths of files' => [true];
        yield 'a path that is no file' => [false];
    }

    #[Test]
    #[DataProvider('attachmentPaths')]
    public function MASS_06_AttachmentsFromPathsKeepTheSources(bool $allFiles): void
    {
        $mailing = self::storeMailing(state: MailingState::Draft);
        $files = ['Törnplan.bin' => random_bytes(3000), 'Anfahrt.txt' => 'Am Steg', 'Einladung.txt' => "Moin,\nbis Sonnabend!\n"];
        $sources = array_combine(array_keys($files), array_map(self::file(...), array_keys($files), $files));
        $paths = array_values($sources);
        $refused = [];
        if (!$allFiles) {
            array_splice($paths, 1, 0, [self::dataDir() . '/source-missing/Liste.pdf']);
            $refused = [new RefusedAttachment('Liste.pdf', AttachmentRefusal::Failed)];
        }

        self::assertEquals($refused, self::service(MailingAttachments::class)->attach((int) $mailing->getId(), $paths));

        self::assertSame(array_keys($files), self::attachedTo($mailing));
        self::assertStorageHolds(...array_keys($files));
        $stored = [];
        foreach (self::connection()->fetchAllAssociative('SELECT owner, stored_name, original_name FROM core__file') as $file) {
            $stored[$file['original_name']] = file_get_contents(sprintf('%s/files/%s/%s', self::dataDir(), $file['owner'], $file['stored_name']));
        }
        self::assertEqualsCanonicalizing($files, $stored, 'The stored files do not have the contents of the source files.');
        foreach ($sources as $name => $path) {
            self::assertFileExists($path, 'A source file was not left in place.');
            self::assertSame($files[$name], file_get_contents($path), 'A source file was changed.');
        }
    }

    /** @return iterable<string, array{string, string, bool}> the method, the right of the account, whether it is served */
    public static function attachmentCallers(): iterable
    {
        foreach (['attach', 'detach'] as $method) {
            yield $method . ' by an account holding only mass_mail.configure' => [$method, MassMailModule::CONFIGURE, false];
            yield $method . ' by an account holding mass_mail.send' => [$method, MassMailModule::SEND, true];
        }
    }

    #[Test]
    #[DataProvider('attachmentCallers')]
    public function SEC_27_Rights(string $method, string $right, bool $served): void
    {
        $mailing = self::storeMailing(state: MailingState::Draft);
        $id = (int) $mailing->getId();
        $attachments = self::service(MailingAttachments::class);
        $kept = [];
        if ($method === 'detach') {
            $container = self::getContainer();
            self::assertSame([], ActsAs::bySystem($container, static fn(): array => $attachments->attach($id, [self::file('Einladung.txt', 'Moin')])));
            $kept = ['Einladung.txt'];
        }
        ActsAs::account(self::getContainer(), 'konto', [$right]);

        $refused = false;
        try {
            if ($method === 'attach') {
                $attachments->attach($id, [self::file('Anfahrt.txt', 'Am Steg')]);
            } else {
                [$file] = ActsAs::bySystem(self::getContainer(), static fn(): array => $attachments->of($id));
                $attachments->detach($id, (int) $file->getId());
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if ($served) {
            self::assertFalse($refused, 'The call was refused.');
            $expected = $method === 'attach' ? ['Anfahrt.txt'] : [];
            self::assertSame($expected, self::attachedTo($mailing));
            self::assertStorageHolds(...$expected);

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($kept, self::attachedTo($mailing), 'The refused call changed the attachments.');
        self::assertStorageHolds(...$kept);
    }

    /** The compose form for a new mail. */
    private function compose(): TestLiveComponent
    {
        $compose = $this->createLiveComponent('MassMail:Compose', [], $this->client);
        // The helper switches it off.
        $this->client->catchExceptions(true);

        return $compose;
    }

    private function openAs(TestPrincipal $principal, string $path): Crawler
    {
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $principal->during($this->client, fn() => $this->client->request('GET', $path));

        return $this->client->getCrawler();
    }

    /** @return list<string> the names of the files the mailing has, in their order */
    private static function attachedTo(Mailing $mailing): array
    {
        return array_map(static fn(StoredFile $file): string => $file->getOriginalName(), self::service(MailingAttachments::class)->of((int) $mailing->getId()));
    }

    /** @return list<string> the names of the attached files in the form, without what stands beside them */
    private static function shownAttachments(Crawler $page): array
    {
        return $page->filter('[data-attachment]')->each(static fn(Crawler $file): string => preg_match('/[\w-]+\.(?:txt|bin)/', $file->text(), $name) === 1 ? $name[0] : $file->text());
    }
}
