<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Repository\UserRepository;

final class AdministratorPasswordCommandTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string OLD_PASSWORD = 'altes-passwort';

    public function testOPS_05_SetsNewPassword(): void
    {
        $tester = self::commandWithAdministrator();

        $tester->setInputs(['neues-pass']);
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid(self::storedAdministrator(), 'neues-pass'));
        self::assertFalse($hasher->isPasswordValid(self::storedAdministrator(), self::OLD_PASSWORD));
    }

    public function testSEC_11_CommandRefusesNineCharacters(): void
    {
        $tester = self::commandWithAdministrator();

        $tester->setInputs(['neun-zeic']);
        $tester->execute([]);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Das Passwort muss mindestens 10 Zeichen haben.', $tester->getDisplay());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid(self::storedAdministrator(), self::OLD_PASSWORD));
    }

    /**
     * The command app:admin:password, with the administrator stored with the old password.
     */
    private static function commandWithAdministrator(): CommandTester
    {
        self::clientWithoutUser();
        self::createUser('admin@example.org', true, self::OLD_PASSWORD);

        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find('app:admin:password'));
    }

    /**
     * The administrator as the database holds it now.
     */
    private static function storedAdministrator(): User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $users = self::getContainer()->get(UserRepository::class);
        $administrator = $users->administrator();
        self::assertNotNull($administrator);

        return $administrator;
    }
}
