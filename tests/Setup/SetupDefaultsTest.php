<?php

namespace Vereinshafen\Core\Tests\Setup;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;

/**
 * What the setup leaves besides the administrator: the area "Verein" and the
 * bank account "Bankkonto" in it, with the finances running.
 */
final class SetupDefaultsTest extends BackupFixture
{
    use ClockSensitiveTrait;

    private const string AREA = 'Verein';

    private const string ACCOUNT = 'Bankkonto';

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/vereinshafen-defaults-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem())->remove($this->folder);
        }
    }

    #[Test]
    public function OPS_09_SetupLeavesAreaAndAccount(): void
    {
        self::mockTime('2030-07-15 10:00:00');
        $this->runSetup();

        $area = self::stored(Area::class, ['name' => self::AREA]);
        $accounts = self::service(EntityManagerInterface::class)->getRepository(Account::class)->findAll();
        self::assertCount(1, $accounts, 'The setup did not leave exactly one account.');
        $account = $accounts[0];
        self::assertSame(self::ACCOUNT, $account->getName());
        self::assertSame(AccountKind::Bank, $account->getKind());
        self::assertSame($area->getId(), $account->getArea()->getId(), 'The account is not in the area "Verein".');
        self::assertSame(0, $account->getOpeningBalanceCents());
        self::assertSame('2030-01-01', $account->getOpeningDate()->format('Y-m-d'));
    }

    #[Test]
    public function OPS_09_DefaultsCanBeChanged(): void
    {
        $this->runSetup();
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $area = self::stored(Area::class, ['name' => self::AREA]);
        $account = self::stored(Account::class, ['name' => self::ACCOUNT]);

        $this->save(sprintf('/system/areas/%d', $area->getId()), ['name' => 'Hafenverein']);
        self::assertResponseRedirects('/system/areas');
        $renamed = self::stored(Area::class, ['name' => 'Hafenverein']);
        self::assertSame($area->getId(), $renamed->getId());
        self::assertSame(0, self::service(EntityManagerInterface::class)->getRepository(Area::class)->count(['name' => self::AREA]));

        $this->save(sprintf('/finance/accounts/%d', $account->getId()), ['name' => 'Barkasse am Steg', 'kind' => 'cash', 'opening_balance' => '125,00', 'opening_date' => '31.12.2024']);
        self::assertResponseRedirects('/finance/accounts');
        $changed = self::stored(Account::class, []);
        self::assertSame($account->getId(), $changed->getId());
        self::assertSame(
            ['Barkasse am Steg', AccountKind::Cash, $area->getId(), 12500, '2024-12-31'],
            [$changed->getName(), $changed->getKind(), $changed->getArea()->getId(), $changed->getOpeningBalanceCents(), $changed->getOpeningDate()->format('Y-m-d')],
        );
    }

    #[Test]
    public function OPS_09_RestoreCreatesNothing(): void
    {
        self::storeAccount('Girokonto', self::area('Hafenverein'));
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:create', ['--output' => $archive]));

        $this->freshInstallation();
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:restore', ['file' => $archive]));

        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame(['Hafenverein'], array_map(static fn(Area $area): string => $area->getName(), $entityManager->getRepository(Area::class)->findAll()));
        self::assertSame(['Girokonto'], array_map(static fn(Account $account): string => $account->getName(), $entityManager->getRepository(Account::class)->findAll()));
    }

    /** Brings the installation into the state before the setup and fills the setup form; it must lead to the login. */
    private function runSetup(): void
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
        self::assertResponseRedirects('/login', 303);
    }

    /** @param array<string, mixed> $input */
    private static function command(string $command, array $input): int
    {
        return (new CommandTester((new Application(self::bootKernel()))->find($command)))->execute($input);
    }
}
