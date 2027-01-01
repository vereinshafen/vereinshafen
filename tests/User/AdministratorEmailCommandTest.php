<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\Repository\UserRepository;

final class AdministratorEmailCommandTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string OLD_EMAIL = 'admin@example.org';

    public function testIAM_18_ChangesEmail(): void
    {
        $client = self::clientWithoutUser();
        self::getContainer()->get('cache.rate_limiter')->clear();
        $tester = self::commandWithAdministrator();

        $tester->execute(['email' => 'neu@example.org']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Die E-Mail-Adresse des Administrators ist geändert.', $tester->getDisplay());
        self::assertSame('neu@example.org', self::storedAdministrator()->getEmail());
        self::assertLogsIn($client, 'neu@example.org');
    }

    /**
     * @return array<string, array{string, string}> address, message of the command
     */
    public static function refusedAddresses(): array
    {
        $tooLong = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.'
            . str_repeat('d', 59) . '.org';

        return [
            'invalid' => ['keine Adresse', 'Dieser Wert ist keine gültige E-Mail-Adresse.'],
            'too long' => [$tooLong, 'Diese Zeichenkette ist zu lang. Sie sollte höchstens 255 Zeichen haben.'],
            'taken' => ['Kassenwart@Example.org', 'Diese E-Mail-Adresse gehört schon einem anderen Benutzer.']
        ];
    }

    #[DataProvider('refusedAddresses')]
    public function testIAM_18_Refused(string $email, string $message): void
    {
        self::clientWithoutUser();
        $tester = self::commandWithAdministrator();
        self::createUser('kassenwart@example.org', false, self::PASSWORD);

        $tester->execute(['email' => $email]);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertSame(self::OLD_EMAIL, self::storedAdministrator()->getEmail());
    }

    /**
     * The command app:admin:email, with the administrator stored with the old address.
     */
    private static function commandWithAdministrator(): CommandTester
    {
        self::createUser(self::OLD_EMAIL, true, self::PASSWORD);

        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find('app:admin:email'));
    }

    /**
     * The administrator as the database holds it now.
     */
    private static function storedAdministrator(): User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $administrator = self::getContainer()->get(UserRepository::class)->administrator();
        self::assertNotNull($administrator);

        return $administrator;
    }

    private static function assertLogsIn(KernelBrowser $client, string $email): void
    {
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => $email, '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
    }
}
