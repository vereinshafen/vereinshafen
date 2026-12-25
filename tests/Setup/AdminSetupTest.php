<?php

namespace Vereinshafen\Core\Tests\Setup;

use Closure;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Setup\AdminSetup;
use Vereinshafen\Core\Setup\FirstMember;
use Vereinshafen\Core\Setup\FirstMemberType;
use Vereinshafen\Core\Setup\SetupType;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;

/** The setup called directly keeps the rules of its two forms and runs only once. */
final class AdminSetupTest extends KernelTestCase
{
    private const string CLUB_NAME = 'TSV Hafenstadt 1898 e. V.';
    private const string EMAIL = 'vorstand@example.org';
    private const string PASSWORD = 'ein-sehr-langes-Passwort';
    private const string MEMBER_EMAIL = 'svea.ankerberg@example.org';
    private const string MEMBER_PASSWORD = 'mein-Passwort-an-Bord';

    /**
     * Each case: the form type, its field, the value the form gets there, the field of the refusal, and the same
     * value given to the service (with the hashes of a valid administrator's and member's password).
     *
     * @return iterable<string, array{class-string, string, mixed, string, Closure(AdminSetup, string, string): mixed}>
     */
    public static function refusals(): iterable
    {
        $tooLong = static fn(int $max): string => str_repeat('a', $max + 1);
        $longEmail = str_repeat('a', 250) . '@example.org';
        $member = static fn(string $hash, string $firstName = 'Svea', string $lastName = 'Ankerberg', string $email = self::MEMBER_EMAIL): FirstMember => new FirstMember($firstName, $lastName, $email, $hash);

        yield 'club name missing' => [SetupType::class, 'club_name', '', 'club_name', static fn(AdminSetup $setup, string $admin) => $setup->run('', self::EMAIL, $admin)];
        yield 'club name too long' => [SetupType::class, 'club_name', $tooLong(190), 'club_name', static fn(AdminSetup $setup, string $admin) => $setup->run($tooLong(190), self::EMAIL, $admin)];
        yield 'e-mail missing' => [SetupType::class, 'email', '', 'email', static fn(AdminSetup $setup, string $admin) => $setup->run(self::CLUB_NAME, '', $admin)];
        yield 'e-mail malformed' => [SetupType::class, 'email', 'keine-adresse', 'email', static fn(AdminSetup $setup, string $admin) => $setup->run(self::CLUB_NAME, 'keine-adresse', $admin)];
        yield 'e-mail too long' => [SetupType::class, 'email', $longEmail, 'email', static fn(AdminSetup $setup, string $admin) => $setup->run(self::CLUB_NAME, $longEmail, $admin)];
        yield 'administrator password too short' => [SetupType::class, 'password', ['first' => 'abcdefghijk', 'second' => 'abcdefghijk'], 'password', static fn(AdminSetup $setup) => $setup->hashAdminPassword('abcdefghijk')];
        yield 'first name missing' => [FirstMemberType::class, 'first_name', '', 'first_member.first_name', static fn(AdminSetup $setup, string $admin, string $hash) => $setup->run(self::CLUB_NAME, self::EMAIL, $admin, $member($hash, firstName: ''))];
        yield 'last name too long' => [FirstMemberType::class, 'last_name', $tooLong(100), 'first_member.last_name', static fn(AdminSetup $setup, string $admin, string $hash) => $setup->run(self::CLUB_NAME, self::EMAIL, $admin, $member($hash, lastName: $tooLong(100)))];
        yield 'member e-mail equal to the administrator\'s' => [FirstMemberType::class, 'email', self::EMAIL, 'first_member.email', static fn(AdminSetup $setup, string $admin, string $hash) => $setup->run(self::CLUB_NAME, self::EMAIL, $admin, $member($hash, email: self::EMAIL))];
        yield 'member password too short' => [FirstMemberType::class, 'password', ['first' => 'abcdefghijk', 'second' => 'abcdefghijk'], 'first_member.password', static fn(AdminSetup $setup) => $setup->hashMemberPassword('abcdefghijk')];
    }

    /**
     * @param class-string                               $type
     * @param Closure(AdminSetup, string, string): mixed $call
     */
    #[Test]
    #[DataProvider('refusals')]
    public function SEC_24_RefusedLikeForm(string $type, string $field, mixed $value, string $refusedField, Closure $call): void
    {
        $container = self::getContainer();
        self::forgetAdministrator();
        $setup = self::adminSetup();

        $forms = $container->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);
        if ($type === SetupType::class) {
            $form = $forms->create(SetupType::class, null, ['csrf_protection' => false]);
            $valid = ['club_name' => self::CLUB_NAME, 'email' => self::EMAIL, 'password' => ['first' => self::PASSWORD, 'second' => self::PASSWORD]];
        } else {
            $form = $forms->create(FirstMemberType::class, null, ['csrf_protection' => false, 'admin_email' => self::EMAIL]);
            $valid = ['first_name' => 'Svea', 'last_name' => 'Ankerberg', 'email' => self::MEMBER_EMAIL, 'password' => ['first' => self::MEMBER_PASSWORD, 'second' => self::MEMBER_PASSWORD]];
        }
        $form->submit([...$valid, $field => $value]);
        $shown = array_map(static fn(FormError $error): string => $error->getMessage(), iterator_to_array($form->get($field)->getErrors(true), false));
        self::assertNotSame([], $shown, 'The form takes the value; the case does not show a rule.');

        ActsAs::system($container);
        $adminHash = $setup->hashAdminPassword(self::PASSWORD);
        $memberHash = $setup->hashMemberPassword(self::MEMBER_PASSWORD);
        $before = self::stored();

        $refusal = null;
        try {
            $call($setup, $adminHash, $memberHash);
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }

        self::assertNotNull($refusal, 'The setup took a value the form refuses.');
        self::assertSame([$refusedField], array_keys($refusal->fields), 'The refusal is not at the field of the form.');
        self::assertSame($shown, array_map(self::text(...), $refusal->of($refusedField)));
        self::assertSame($before, self::stored(), 'The refused setup stored something.');
        self::assertSame(0, self::rows('core__admin'), 'The refused setup stored an administrator.');
    }

    #[Test]
    public function SEC_24_SecondSetup(): void
    {
        $container = self::getContainer();
        self::forgetAdministrator();
        $setup = self::adminSetup();
        ActsAs::system($container);
        $setup->run(self::CLUB_NAME, self::EMAIL, $setup->hashAdminPassword(self::PASSWORD));
        $before = self::stored();
        self::assertSame(1, self::rows('core__admin'), 'The first setup stored no administrator.');

        $refusal = null;
        try {
            $setup->run('Ruderclub Unterwasser', 'kasse@example.org', $setup->hashAdminPassword('ein-anderes-langes-Passwort'));
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }

        self::assertNotNull($refusal, 'The setup ran a second time.');
        self::assertSame(['Die Einrichtung ist bereits abgeschlossen.'], array_map(self::text(...), array_merge(...array_values($refusal->fields))));
        self::assertSame($before, self::stored(), 'The second setup changed the administrator, the club name or the areas.');
    }

    /** The application remembers an existing administrator in its cache, which outlives the test's transaction. */
    private static function forgetAdministrator(): void
    {
        $cache = self::getContainer()->get('cache.app');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    private static function adminSetup(): AdminSetup
    {
        $setup = self::getContainer()->get(AdminSetup::class);
        self::assertInstanceOf(AdminSetup::class, $setup);

        return $setup;
    }

    private static function text(RefusedMessage $message): string
    {
        $rules = self::getContainer()->get(InputRules::class);
        self::assertInstanceOf(InputRules::class, $rules);

        return $rules->text($message);
    }

    /** @return array{list<array<string, mixed>>, mixed, list<array<string, mixed>>} the administrators, the club name and the areas */
    private static function stored(): array
    {
        $settings = self::getContainer()->get(Settings::class);
        self::assertInstanceOf(Settings::class, $settings);

        return [
            self::connection()->fetchAllAssociative('SELECT * FROM core__admin ORDER BY id'),
            $settings->get('club.name'),
            self::connection()->fetchAllAssociative('SELECT * FROM core__area ORDER BY id'),
        ];
    }

    private static function rows(string $table): int
    {
        return (int) self::connection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
