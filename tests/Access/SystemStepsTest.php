<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Vereinshafen\Core\Install\UpdateRun;
use Vereinshafen\Core\Module\TakeOverMail;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Tests\Support\ActingProbe;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;
use Vereinshafen\Members\Member\Member;

/**
 * What the application does by itself acts as the system (SEC-20), seen by
 * the write probe of the fixture module "acting": it records who acts at
 * every write to the database, also in the kernels a run boots for its steps.
 */
#[WritesPublicAssets]
final class SystemStepsTest extends BackupFixture
{
    private const string ARCHIVE = 'vereinshafen-backup-20250601-120000.tar.gz';

    /** More requests than any update of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 200;

    /** A service of the new version of the module that cannot be built, so its start check fails. */
    private const string BROKEN_SERVICES = <<<'YAML'
        services:
            shaky.service:
                class: stdClass
                public: true
                properties: { missing: '@fixture.not_there' }
        YAML;

    protected static function modules(): array
    {
        return ['members', 'finance', 'acting'];
    }

    /** @return iterable<string, array{string}> */
    public static function systemSteps(): iterable
    {
        yield 'a restore in the browser' => ['restore'];
        yield 'the take-over of a replaced module that fails, with its notice mail' => ['take-over'];
        yield 'a failed step of an update without a command line, with its notice mail' => ['update'];
        yield 'the notice mail asked for in a request with an account logged in' => ['request'];
    }

    #[Test]
    #[DataProvider('systemSteps')]
    public function SEC_20_SystemSteps(string $case): void
    {
        if ($case === 'restore') {
            $this->restoreInBrowser();
            self::stored(Member::class, ['firstName' => 'Erika']);
            self::assertNotSame([], ActingProbe::writers(self::dataDir(), 'members__member'), 'The probe saw no write of the restore to the members.');
        } else {
            $gamma = self::moduleWithPage('gamma');
            self::writeState(self::readState()->with(self::storedEntry($gamma, 'gamma')));
            if ($case === 'request') {
                // The steps boot a kernel without modules, where the probe is not: the mail is asked for in the full kernel.
                $mail = self::getContainer()->get(TakeOverMail::class);
                self::assertInstanceOf(TakeOverMail::class, $mail);
                $requests = self::getContainer()->get('request_stack');
                self::assertInstanceOf(RequestStack::class, $requests);
                $requests->push(Request::create('/'));
                self::actAs();
                ActingProbe::clear(self::dataDir());
                $mail->notify(self::readState(), 'gamma', '1.0.0', 'The step failed.');
                self::assertCount(1, self::administratorMails(), 'The notice mail was not queued.');
                self::assertSame(['system'], array_values(array_unique(ActingProbe::writers(self::dataDir(), 'core__mail_message'))), 'The notice mail was not written as the system.');
            } elseif ($case === 'take-over') {
                self::newModuleVersion($gamma, '2.0.0', ['config/services.yaml' => self::BROKEN_SERVICES]);
                ActingProbe::clear(self::dataDir());
                self::takeOver('gamma');
            } else {
                // The folder changes with the same version, as in an update by file access.
                self::newModuleVersion($gamma, '1.0.0', ['config/services.yaml' => self::BROKEN_SERVICES]);
                file_put_contents(self::dataDir() . '/installed.json', json_encode(['version' => '0.0.1']));
                ActingProbe::clear(self::dataDir());
                self::updateInBrowser();
            }
            if ($case !== 'request') {
                clearstatcache();
                self::assertNotNull(self::readState()->modules['gamma']->faulty, 'The module whose take-over failed is not faulty.');
                self::assertCount(1, self::administratorMails(), 'The failure sent not one notice mail to the administrator.');
            }
        }

        $writes = ActingProbe::writes(self::dataDir());
        foreach ($writes as $write) {
            self::assertSame('system', $write['actor'], sprintf('A write of the %s to %s was done as %s.', $case, $write['table'], $write['actor']));
        }
    }

    /** Writes an archive with a member, restores it in a fresh installation through the setup page; the probe is emptied right before the restore starts. */
    private function restoreInBrowser(): void
    {
        self::storeMember(self::input('Erika', 'Musterfrau'));
        // The archive holds the data directory, the probe file with it: the restore would bring back the writes of the set-up above.
        ActingProbe::clear(self::dataDir());
        $archive = self::outsideDir() . '/' . self::ARCHIVE;
        $tester = new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:create'));
        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $archive]));
        $kept = sys_get_temp_dir() . '/' . bin2hex(random_bytes(6)) . '-' . self::ARCHIVE;
        $filesystem = new Filesystem();
        $filesystem->copy($archive, $kept);

        try {
            $this->freshInstallation();
            $filesystem->copy($kept, self::dataDir() . '/restore/' . self::ARCHIVE);
        } finally {
            $filesystem->remove($kept);
        }
        $page = $this->client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);

        ActingProbe::clear(self::dataDir());
        $this->client->submit(self::archiveForm($page, self::ARCHIVE));
        $this->runToEnd(LoginForm::followRedirects($this->client));
        self::assertSame('/login', $this->client->getRequest()->getPathInfo(), 'The restore does not lead to the login.');
        self::ensureKernelShutdown();
    }

    /** Runs the update as the update page does, one request with a new run per step, until it is done; a failed step is repeated by the next call. */
    private static function updateInBrowser(): void
    {
        self::ensureKernelShutdown();
        $config = ['DATABASE_URL' => self::databaseUrl()];
        for ($calls = 0; $calls < self::MAX_CALLS; ++$calls) {
            clearstatcache();
            $progress = self::updateStep(new UpdateRun(dirname(__DIR__, 2), $config));
            if ($progress->status === StepStatus::Done) {
                self::ensureKernelShutdown();

                return;
            }
        }

        self::fail('The update does not end.');
    }
}
