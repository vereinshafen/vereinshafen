<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\MessageBusInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\ActingProbe;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Log\LogAction;
use Vereinshafen\Fixture\Acting\BookCommand;
use Vereinshafen\Fixture\Acting\BookController;
use Vereinshafen\Fixture\Acting\BookMessage;
use Vereinshafen\Fixture\Acting\BookTask;
use Vereinshafen\Members\Member\Member;

/**
 * Who acts in what a module starts (SEC-20, SEC-21) and how the system is
 * shown as an author (SEC-22), with the fixture module "acting": its command,
 * scheduled task, queued message and public page each book one euro, and it
 * records who acts at the events of the core it listens to.
 */
final class ModuleActorTest extends BackupFixture
{
    private const array FIRST_MEMBER = [
        'first_member[first_name]' => 'Svea',
        'first_member[last_name]' => 'Ankerberg',
        'first_member[email]' => 'svea@example.org',
        'first_member[password][first]' => 'mein-Passwort-an-Bord',
        'first_member[password][second]' => 'mein-Passwort-an-Bord',
    ];

    protected static function modules(): array
    {
        return ['members', 'login', 'finance', 'acting'];
    }

    /** @return iterable<string, array{bool}> whether the web address starts the run */
    public static function backgroundRuns(): iterable
    {
        yield 'vereinshafen:cron' => [false];
        yield 'the cron web address with a member without finance rights logged in' => [true];
    }

    #[Test]
    #[DataProvider('backgroundRuns')]
    public function SEC_20_Background(bool $web): void
    {
        self::storeAccount();
        self::service(MessageBusInterface::class)->dispatch(new BookMessage());

        if ($web) {
            $token = self::service(CronToken::class)->get();
            $visitor = new TestPrincipal('member:' . self::storeMember(self::input('Jan', 'Brandt'))->getId());
            $this->client->loginUser(self::administrator(), AdminFixture::FIREWALL);
            $visitor->during($this->client, fn() => $this->client->request('GET', '/cron/' . $token));
            self::assertResponseStatusCodeSame(200);
            self::assertSame('ok', $this->client->getResponse()->getContent());
        } else {
            self::assertSame(0, self::command('vereinshafen:cron'));
        }

        self::assertSame(['system'], self::createdBy(BookTask::PURPOSE), 'The scheduled task did not book once as the system.');
        self::assertSame(['system'], self::createdBy(BookMessage::PURPOSE), 'The queued message did not book once as the system.');
    }

    #[Test]
    public function SEC_21_ModuleCommand(): void
    {
        self::storeAccount();

        self::assertSame(0, self::command('vereinshafen:acting:book'), 'The command of the module did not book.');

        self::assertSame(['system'], self::createdBy(BookCommand::PURPOSE));
    }

    #[Test]
    public function SEC_21_PageActsAsVisitor(): void
    {
        self::storeAccount();
        $member = self::storeMember(self::input('Jan', 'Brandt'));
        $booker = self::principal('member:' . $member->getId(), ['finance.book']);

        // A fresh browser: nobody is logged in.
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->request('POST', '/acting/book');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('refused', $this->client->getResponse()->getContent());
        self::assertSame([], self::createdBy(BookController::PURPOSE), 'A visitor without a login booked.');
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'), 'Something was booked for a visitor without a login.');

        $this->requestAs($booker, '/acting/book', 'POST');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['member:' . $member->getId()], self::createdBy(BookController::PURPOSE));
    }

    /** @return iterable<string, array{string, string}> the event and who acts when the module hears it ("admin": the account that made the change) */
    public static function systemEvents(): iterable
    {
        yield 'SetupCompleted in the setup' => ['SetupCompleted', 'system'];
        yield 'MemberDeleted after a deletion through the member page by an account' => ['MemberDeleted', 'system'];
        yield 'MemberSaved after a change through the member page' => ['MemberSaved', 'admin'];
    }

    #[Test]
    #[DataProvider('systemEvents')]
    public function SEC_21_SystemEvents(string $event, string $actor): void
    {
        if ($event === 'SetupCompleted') {
            $page = $this->sendFirstPage();
            ActingProbe::clear(self::dataDir());
            $this->client->submit($page->selectButton('Überspringen')->form());
            self::assertResponseRedirects('/login', 303);
        } else {
            $member = self::storeMember(self::input('Svea', 'Ankerberg'));
            $path = sprintf('/members/%d/edit', $member->getId());
            ActingProbe::clear(self::dataDir());
            if ($event === 'MemberDeleted') {
                $this->delete($path, 'Mitglied löschen');
                self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM members__member'), 'The member was not deleted.');
            } else {
                $this->save($path, ['city' => 'Kiel']);
                self::assertResponseRedirects();
            }
        }

        self::assertSame([$actor], ActingProbe::eventActors(self::dataDir(), $event), sprintf('The module did not hear %s once as %s.', $event, $actor));
    }

    #[Test]
    public function SEC_21_NoScopeByType(): void
    {
        self::assertTrue(class_exists(SystemScope::class), 'The core has no SystemScope.');
        $module = self::writePackage('opener');
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($module->path . '/src/OpenCommand.php', sprintf(
            <<<'PHP'
                <?php

                namespace %s;

                #[\Symfony\Component\Console\Attribute\AsCommand('vereinshafen:opener:open')]
                final class OpenCommand extends \Symfony\Component\Console\Command\Command
                {
                    public function __construct(private readonly \Vereinshafen\Core\Access\SystemScope $scope)
                    {
                        parent::__construct();
                    }
                }

                PHP,
            $namespace
        ));
        $filesystem->dumpFile(
            $module->path . '/config/services.yaml',
            sprintf("services:\n    _defaults: { autowire: true, autoconfigure: true }\n    %s\\OpenCommand: ~\n", $namespace)
        );
        self::writeState(self::readState()->with(self::entry(InstalledModule::fromFolder($module->path), false)));

        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);
        $status = $manager->enable('opener');

        self::assertSame(ModuleCondition::Faulty, $status->condition, (string) $status->message);
        self::assertStringContainsString($namespace . '\OpenCommand', (string) $status->message);
        self::assertFalse(self::readState()->modules['opener']->enabled, 'The module that asks for the system scope by its type was switched on.');
    }

    /** @return iterable<string, array{string}> */
    public static function systemAuthors(): iterable
    {
        yield 'the booking log of a booking by vereinshafen:acting:book' => ['booking'];
        yield 'the change log of the first member of a fresh setup' => ['first member'];
    }

    #[Test]
    #[DataProvider('systemAuthors')]
    public function SEC_22_ShownAsSystem(string $case): void
    {
        if ($case === 'booking') {
            self::storeAccount();
            self::assertSame(0, self::command('vereinshafen:acting:book'), 'The command of the module did not book.');
            $id = (int) self::stored(Booking::class, ['purpose' => BookCommand::PURPOSE])->getId();
            $page = $this->asAdministrator('/finance/bookings/' . $id);
            $authors = $page->filter('[data-log-row]')->each(static fn(Crawler $row): string => trim($row->children()->eq(1)->text()));
        } else {
            $page = $this->sendFirstPage();
            $this->client->submit($page->selectButton('Einrichtung abschließen')->form(), self::FIRST_MEMBER);
            self::assertResponseRedirects('/login', 303);
            $id = (int) self::stored(Member::class, ['firstName' => 'Svea'])->getId();
            $page = $this->asAdministrator(sprintf('/members/%d', $id));
            $authors = self::changeRows($page);
        }

        self::assertNotSame([], $authors, 'The log shows no row.');
        foreach ($authors as $author) {
            self::assertStringContainsString('System', $author, sprintf('The log of the %s shows another author.', $case));
            self::assertStringNotContainsString(AdminFixture::EMAIL, $author, sprintf('The log of the %s shows the administrator.', $case));
        }
    }

    /** Runs the console command like a new process, in a kernel of its own without anybody logged in; returns its exit code. */
    private static function command(string $name): int
    {
        return (new CommandTester((new Application(self::bootKernel()))->find($name)))->execute([]);
    }

    /**
     * Who is logged as the author of each booking of the fixture module with this purpose.
     *
     * @return list<string>
     */
    private static function createdBy(string $purpose): array
    {
        $authors = [];
        foreach (self::logEntries() as $entry) {
            if ($entry->getAction() === LogAction::Created && $entry->getBooking()->getPurpose() === $purpose) {
                $authors[] = $entry->getPrincipalKey();
            }
        }

        return $authors;
    }

    /** Opens the page in a new browser of the administrator. */
    private function asAdministrator(string $path): Crawler
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->loginUser(self::administrator(), AdminFixture::FIREWALL);
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    private static function administrator(): Admin
    {
        return self::stored(Admin::class, ['email' => AdminFixture::EMAIL]);
    }

    /**
     * The text of each row of the card "Änderungen" on the member page.
     *
     * @return list<string>
     */
    private static function changeRows(Crawler $page): array
    {
        $cards = $page->filter('.card')->reduce(static fn(Crawler $card): bool => $card->filter('h1, h2, h3, h4, h5, .card-title, .card-header')->reduce(
            static fn(Crawler $heading): bool => trim($heading->text()) === 'Änderungen'
        )->count() > 0);
        self::assertCount(1, $cards, 'The member page shows no card "Änderungen".');

        return array_values(array_filter($cards->filter('tr')->each(
            static fn(Crawler $row): ?string => $row->filter('td')->count() > 0 ? $row->text() : null
        )));
    }
}
