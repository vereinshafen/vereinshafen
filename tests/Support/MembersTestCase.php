<?php

namespace Vereinshafen\Core\Tests\Support;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Assert;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\Email;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\PeriodInput;
use Vereinshafen\Members\Rank\FeeInterval;
use Vereinshafen\Members\Rank\FeeKind;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

/**
 * Base of the tests of the module "members" and of those that use it: the
 * modules() are installed and migrated, and the administrator is logged in
 * with $this->client.
 *
 * The store...() helpers write through the entities, not the services. They
 * take entities from before a request too; read changes with self::stored().
 */
#[SkipDatabaseRollback]
abstract class MembersTestCase extends ModuleTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        self::install(on: static::modules());
        $this->client = self::createClient();
        foreach (static::modules() as $id) {
            self::service(MigrationRunner::class)->migrate($id);
        }
        AdminFixture::logIn($this->client);
    }

    /** @return list<string> the modules that run, a required one before those that require it */
    protected static function modules(): array
    {
        return ['members'];
    }

    /**
     * Brings the installation into the state before the setup, fills the
     * first page of the setup (club and administrator) and follows it to the
     * second page "Erstes Mitglied", which it returns.
     */
    protected function sendFirstPage(): Crawler
    {
        self::removeAdministrator();
        $this->client->restart();
        $page = $this->client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('input[type="password"]')->closest('form');
        self::assertNotNull($form, 'The page has no setup form.');
        $this->client->submit($form->form(), [
            'club_name' => 'TSV Hafenstadt 1898 e. V.',
            'email' => AdminFixture::EMAIL,
            'password[first]' => AdminFixture::PASSWORD,
            'password[second]' => AdminFixture::PASSWORD,
        ]);
        self::assertResponseRedirects('/setup', 303, 'The first page of the setup does not lead to the second.');
        $page = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->selectButton('Überspringen'), 'The second page of the setup has no button "Überspringen".');

        return $page;
    }

    /** Removes the administrator, also from what the application remembers in its cache (see AdminFixture::withoutAdmin()). */
    protected static function removeAdministrator(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        foreach ($entityManager->getRepository(Admin::class)->findAll() as $admin) {
            $entityManager->remove($admin);
        }
        $entityManager->flush();
        $entityManager->clear();
        $cache = self::getContainer()->get('cache.app');
        Assert::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected static function storeStatus(string $name, int $position = 1): Status
    {
        return self::store(new Status($name, $position));
    }

    protected static function storeRank(string $name, FeeKind $kind = FeeKind::Normal, FeeInterval $interval = FeeInterval::Yearly, int $cents = 6000): Rank
    {
        return self::store(new Rank($name, $kind, $interval, $cents));
    }

    /** @param list<string> $options */
    protected static function storeField(string $key, string $label, FieldType $type = FieldType::Text, array $options = [], int $position = 1, bool $inList = true, bool $required = false): Field
    {
        return self::store($required
            ? new Field($key, $label, $type, $options, $position, $inList, true)
            : new Field($key, $label, $type, $options, $position, $inList));
    }

    protected static function input(string $firstName, string $lastName, ?Status $status = null, ?Rank $rank = null): MemberInput
    {
        $input = new MemberInput();
        $input->firstName = $firstName;
        $input->lastName = $lastName;
        $input->status = $status;
        $input->rank = $rank;

        return $input;
    }

    /** Both dates are days like "2019-03-01", or count from today like "-1 day". */
    protected static function period(string $joinedOn, ?string $leftOn = null): PeriodInput
    {
        // Midnight in PHP's own zone, as the form and the database deliver a day.
        $day = static fn(string $date): DateTimeImmutable => new DateTimeImmutable(Member::today()->modify($date)->format('Y-m-d'));

        return new PeriodInput($day($joinedOn), $leftOn === null ? null : $day($leftOn));
    }

    /** @param array<int, string> $values field id => stored text, e.g. "2026-12-31" or "1" */
    protected static function storeMember(MemberInput $input, array $values = []): Member
    {
        $entityManager = self::service(EntityManagerInterface::class);
        // The entities may come from before a request, which has an entity manager of its own.
        $input->status = $input->status === null ? null : $entityManager->find(Status::class, $input->status->getId());
        $input->rank = $input->rank === null ? null : $entityManager->find(Rank::class, $input->rank->getId());
        $member = self::store(new Member($input));
        foreach ($values as $fieldId => $value) {
            $field = $entityManager->find(Field::class, $fieldId);
            self::assertInstanceOf(Field::class, $field);
            $member->setValue($field, $value);
        }
        $entityManager->flush();

        return $member;
    }

    /**
     * The only entity with these properties, as it is in the database now.
     *
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $criteria
     *
     * @return T
     */
    protected static function stored(string $class, array $criteria): object
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $found = $entityManager->getRepository($class)->findBy($criteria);
        self::assertCount(1, $found, sprintf('%s is not stored exactly once: %s', $class, json_encode($criteria)));

        return $found[0];
    }

    /**
     * Every custom value in the database, by member and field id.
     *
     * @return array<int, array<int, string>>
     */
    protected static function storedValues(): array
    {
        $values = [];
        foreach (self::connection()->fetchAllNumeric('SELECT member_id, field_id, value FROM members__field_value ORDER BY member_id, field_id') as [$member, $field, $value]) {
            $values[(int) $member][(int) $field] = (string) $value;
        }

        return $values;
    }

    /**
     * What the module stores (members, periods, values, the change log, address changes, statuses,
     * ranks, fields) and the outbox, each table as a sorted list of its rows.
     *
     * @return array<string, list<string>>
     */
    protected static function membersState(): array
    {
        $state = [];
        foreach (['members__member', 'members__period', 'members__field_value', 'members__change', 'members__email_change', 'members__status', 'members__rank', 'members__field', 'core__mail_message'] as $table) {
            $rows = array_map(static fn(array $row): string => (string) json_encode($row), self::connection()->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $state[$table] = $rows;
        }

        return $state;
    }

    /**
     * Submits a form of the type without CSRF protection and returns the texts of the errors it shows
     * at the field and below it; the field is a path of form names like "custom.f3". A form that shows
     * none fails the test: the case shows no rule.
     *
     * @param class-string<FormTypeInterface<mixed>> $type
     * @param array<string, mixed>                   $options
     * @param array<string, mixed>                   $submitted
     *
     * @return list<string>
     */
    protected static function formErrors(string $type, mixed $data, array $options, array $submitted, string $field): array
    {
        $form = self::service(FormFactoryInterface::class)->create($type, $data, ['csrf_protection' => false] + $options);
        $form->submit($submitted);
        $target = $form;
        foreach (explode('.', $field) as $name) {
            $target = $target->get($name);
        }
        $texts = [];
        foreach ($target->getErrors(true) as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $texts[] = $error->getMessage();
        }
        self::assertNotSame([], $texts, sprintf('The form takes the value at "%s"; the case shows no rule.', $field));

        return $texts;
    }

    /**
     * The call is refused with InputRefusedException at the field and no other, with these texts
     * (null: any), and stores nothing of membersState().
     *
     * @param list<string>|null $texts
     * @param callable(): mixed $call
     */
    protected static function assertInputRefused(string $field, ?array $texts, callable $call): void
    {
        $before = self::membersState();
        $refusal = null;
        try {
            $call();
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, sprintf('The service took input the rules refuse at "%s".', $field));
        self::assertSame([$field], array_keys($refusal->fields), 'The refusal is not at the field.');
        if ($texts !== null) {
            $rules = self::service(InputRules::class);
            self::assertEqualsCanonicalizing($texts, array_map($rules->text(...), $refusal->of($field)), 'The refusal does not carry the texts of the form.');
        }
        self::assertSame($before, self::membersState(), 'The refused call stored something.');
    }

    /**
     * Opens the page, fills its form and presses "Speichern"; redirects are not followed.
     *
     * @param array<string, mixed> $values field name => value, true or false for a checkbox
     */
    protected function save(string $path, array $values): Crawler
    {
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);

        return $this->client->submit($page->selectButton('Speichern')->form(), $values);
    }

    /** Confirms the deletion on the page and returns the page it leads to; $button is the text of the button in the dialog. */
    protected function delete(string $path, string $button): Crawler
    {
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $this->client->submit($page->filter('form[action$="/delete"]')->selectButton($button)->form());

        return LoginForm::followRedirects($this->client);
    }

    /** The last answer is the form again, with an error at the field. */
    protected static function assertRefusedAt(string $field, Crawler $page): void
    {
        self::assertResponseStatusCodeSame(422);
        $input = $page->filter(sprintf('[name="%s"]', $field));
        self::assertGreaterThan(0, $input->count(), sprintf('The form has no field "%s".', $field));
        $row = $input->first()->closest('.mb-3');
        self::assertNotNull($row, sprintf('The field "%s" stands in no form row.', $field));
        self::assertCount(1, $row->filter('.invalid-feedback'), sprintf('No error stands at the field "%s".', $field));
    }

    /** The page shows an error message with exactly this number of members in it. */
    protected static function assertErrorNames(int $members, Crawler $page): void
    {
        $errors = implode(' ', $page->filter('.alert-danger, .invalid-feedback')->each(static fn(Crawler $error): string => $error->text()));
        self::assertMatchesRegularExpression(sprintf('/(?<!\d)%d(?!\d)/', $members), $errors, 'No error message names the number of members.');
    }

    /**
     * The list on the page has exactly one row for each of the texts, in this order.
     *
     * @param list<string> $texts a text of each row
     */
    protected static function assertRows(array $texts, Crawler $page): void
    {
        $rows = $page->filter('[data-list-row]')->each(static fn(Crawler $row): string => $row->text());
        self::assertCount(count($texts), $rows, 'The list shows: ' . implode(' | ', $rows));
        foreach ($texts as $index => $text) {
            self::assertStringContainsString($text, $rows[$index], 'The list shows: ' . implode(' | ', $rows));
        }
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected static function store(object $entity): object
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist($entity);
        $entityManager->flush();

        return $entity;
    }

    /**
     * Changes the mail in the outbox without an event.
     *
     * @param string $claimed when its delivery began, e.g. "-11 minutes"
     */
    protected static function setMailState(int $mailId, MailState $state, string $claimed = 'now'): void
    {
        self::assertSame(1, self::connection()->update(
            'core__mail_message',
            ['state' => $state->value, 'claimed_at' => new DateTimeImmutable($claimed, new DateTimeZone('UTC'))],
            ['id' => $mailId],
            ['claimed_at' => Types::DATETIME_IMMUTABLE]
        ));
    }

    /** @return list<int> the ids of all mails in the outbox, in their order */
    protected static function mailIds(): array
    {
        return array_map(intval(...), self::connection()->fetchFirstColumn('SELECT id FROM core__mail_message ORDER BY id'));
    }

    /** @return list<string> the addresses the mail server accepted a mail for, in this order */
    protected static function sentTo(): array
    {
        $addresses = [];
        foreach (self::mailServer()->sent as $mail) {
            self::assertInstanceOf(Email::class, $mail);
            foreach ($mail->getTo() as $to) {
                $addresses[] = $to->getAddress();
            }
        }

        return $addresses;
    }

    protected static function saveMailSettings(): void
    {
        $settings = new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Segelverein');
        self::service(MailSettingsStore::class)->save($settings, false);
    }

    /** One background run: first the due tasks, then the queued mails. */
    protected static function runCron(): void
    {
        self::assertTrue(self::service(CronRunner::class)->run(), 'Another run holds the lock.');
    }

    /** Lets time pass for the messages that wait in the queue, which follow the real clock, and for the mocked clock of a test that has one. */
    protected static function advance(int $seconds): void
    {
        $clock = Clock::get();
        if ($clock instanceof MockClock) {
            $clock->sleep($seconds);
        }
        foreach (self::connection()->fetchAllKeyValue('SELECT id, available_at FROM core__messenger_messages') as $id => $time) {
            $earlier = (new DateTimeImmutable((string) $time))->modify('-' . $seconds . ' seconds');
            self::connection()->update('core__messenger_messages', ['available_at' => $earlier->format('Y-m-d H:i:s')], ['id' => $id]);
        }
    }

    protected static function mailServer(): RecordingTransportFactory
    {
        $server = self::service(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);

        return $server;
    }

    /** A file as the browser uploads it. */
    protected static function upload(string $name, string $content): UploadedFile
    {
        $path = self::dataDir() . '/upload-' . bin2hex(random_bytes(6));
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'application/octet-stream', test: true);
    }

    /** A file named exactly $name in a fresh folder below the data directory, as a service takes it; returns its path. */
    protected static function file(string $name, string $content): string
    {
        $folder = self::dataDir() . '/source-' . bin2hex(random_bytes(6));
        mkdir($folder, 0o777, true);
        $path = $folder . '/' . $name;
        file_put_contents($path, $content);

        return $path;
    }

    /** The storage holds exactly the files with these names, each with its content. */
    protected static function assertStorageHolds(string ...$names): void
    {
        $files = self::connection()->fetchAllAssociative('SELECT owner, stored_name, original_name FROM core__file');
        self::assertEqualsCanonicalizing($names, array_column($files, 'original_name'));
        self::assertEqualsCanonicalizing(
            array_map(static fn(array $file): string => sprintf('%s/files/%s/%s', self::dataDir(), $file['owner'], $file['stored_name']), $files),
            glob(self::dataDir() . '/files/*/*') ?: [],
            'The contents on the disk are not those of the files.'
        );
    }
}
