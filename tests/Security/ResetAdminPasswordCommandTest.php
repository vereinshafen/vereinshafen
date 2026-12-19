<?php

namespace Vereinshafen\Core\Tests\Security;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class ResetAdminPasswordCommandTest extends WebTestCase
{
    private const string NAME = 'vereinshafen:admin:reset-password';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';

    #[Test]
    public function OPS_04_ResetsAdministratorPassword(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        $tester = self::tester($client);
        $tester->setInputs([self::NEW_PASSWORD, self::NEW_PASSWORD]);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
        self::assertTrue(self::accepts($client, self::NEW_PASSWORD), 'The new password does not log in.');
        self::assertFalse(self::accepts($client, AdminFixture::PASSWORD), 'The old password still logs in.');
    }

    /** @param list<string>|null $inputs null: non-interactive */
    #[Test]
    #[DataProvider('invalidInput')]
    public function OPS_04_RefusesInvalidInput(bool $withAdmin, ?array $inputs): void
    {
        $client = self::createClient();
        if ($withAdmin) {
            AdminFixture::create($client);
        } else {
            AdminFixture::withoutAdmin($client);
        }

        $tester = self::tester($client);
        if ($inputs === null) {
            $exitCode = $tester->execute([], ['interactive' => false]);
        } else {
            $tester->setInputs($inputs);
            $exitCode = $tester->execute([]);
        }

        self::assertNotSame(Command::SUCCESS, $exitCode, 'The command did not refuse.');
        self::assertNotSame([], self::messageLines($tester->getDisplay()), 'The command refused without a message.');
        if ($withAdmin) {
            self::assertTrue(self::accepts($client, AdminFixture::PASSWORD), 'The password was changed.');
        } else {
            self::assertSame([], self::admins($client), 'The command created an administrator.');
        }
    }

    /** @return iterable<string, array{bool, list<string>|null}> */
    public static function invalidInput(): iterable
    {
        yield 'password under 12 characters' => [true, ['elf-Zeichen', 'elf-Zeichen']];
        yield 'two differing entries' => [true, [self::NEW_PASSWORD, self::NEW_PASSWORD . '-anders']];
        yield 'no administrator yet' => [false, [self::NEW_PASSWORD, self::NEW_PASSWORD]];
        yield 'non-interactive input' => [true, null];
    }

    private static function tester(KernelBrowser $client): CommandTester
    {
        return new CommandTester((new Application($client->getKernel()))->find(self::NAME));
    }

    /** Whether the stored administrator password matches, as the login checks it. */
    private static function accepts(KernelBrowser $client, string $password): bool
    {
        $admins = self::admins($client);
        self::assertCount(1, $admins);

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $client->getContainer()->get(UserPasswordHasherInterface::class);

        return $hasher->isPasswordValid($admins[0], $password);
    }

    /** @return list<Admin> as stored, not as cached by the entity manager */
    private static function admins(KernelBrowser $client): array
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(Admin::class)->findAll();
    }

    /**
     * The output without the questions and their answer prompts.
     *
     * @return list<string>
     */
    private static function messageLines(string $display): array
    {
        $lines = array_map(trim(...), explode("\n", $display));

        return array_values(array_filter(
            $lines,
            static fn(string $line): bool => $line !== '' && $line !== '>' && !str_ends_with($line, ':') && !str_ends_with($line, '?'),
        ));
    }
}
