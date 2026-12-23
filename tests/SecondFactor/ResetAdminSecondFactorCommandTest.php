<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;

final class ResetAdminSecondFactorCommandTest extends WebTestCase
{
    private const string NAME = 'vereinshafen:admin:reset-second-factor';

    #[Test]
    public function IAM_19_CommandResetsAdministrator(): void
    {
        $client = self::createClient();
        // Failed logins of earlier tests would count against the same address.
        if ($client->getContainer()->has('cache.rate_limiter')) {
            $limits = $client->getContainer()->get('cache.rate_limiter');
            self::assertInstanceOf(CacheItemPoolInterface::class, $limits);
            $limits->clear();
        }
        AdminFixture::create($client);
        $container = $client->getContainer();
        SecondFactorFixture::totp($container, 'admin');
        SecondFactorFixture::recoveryCodes($container, 'admin');

        LoginForm::submit($client, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertRouteSame('core_second_step', [], 'Before the reset the password alone did not lead to the code page.');
        $client->restart();

        $tester = new CommandTester((new Application($client->getKernel()))->find(self::NAME));
        // A confirmation the command may ask is answered with yes.
        $tester->setInputs(['yes']);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
        self::assertNotSame('', trim($tester->getDisplay()), 'The command does not say what it removed.');
        $container = $client->getContainer();
        self::assertSame(0, SecondFactorFixture::factorCount($container, 'admin'), 'The administrator still has a factor.');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount($container, 'admin'), 'The administrator still has recovery codes.');

        LoginForm::submit($client, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertRouteSame('core_dashboard', [], 'After the reset the password alone did not log the administrator in.');
    }
}
