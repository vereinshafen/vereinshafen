<?php

namespace Vereinshafen\Core\Tests\Setup;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\WithoutProcesses;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;
use Vereinshafen\Members\Member\Member;

/**
 * The setup page offers each archive of the restore folder by its name in a
 * form. While the restore runs, the page shows an element with
 * data-controller "step-run" holding a form; submitting it does the next
 * step, and the page repeats this until the element is gone.
 *
 * Where no process can be started, the page shows instead, while a run
 * request is due, an element with data-controller "module-run": its value
 * data-module-run-url-value names the run request, its form (with the hidden
 * field "ended") advances the restore, as on the module page.
 */
#[WritesPublicAssets]
final class SetupRestoreTest extends BackupFixture
{
    use WithoutProcesses;

    private const string ARCHIVE = 'vereinshafen-backup-20250601-120000.tar.gz';

    /** A member stored after the archive was written, which a restore would remove. */
    private const string LATER_EMAIL = 'hein@example.org';

    /** More calls than any restore of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 200;

    /** The id of the switched-on copied module with a style sheet. */
    private const string STYLED_MODULE = 'hafenstil';

    private const string STYLE = '.hafenstil-restored { color: #123456; }';

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/vereinshafen-upload-' . bin2hex(random_bytes(6));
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

    /** @return iterable<string, array{string}> */
    public static function ways(): iterable
    {
        yield 'folder' => ['folder'];
        yield 'upload' => ['upload'];
        yield 'after setup' => ['after setup'];
    }

    #[Test]
    #[DataProvider('ways')]
    public function HOST_14_RestoreInSetup(string $way): void
    {
        self::fill();
        $archive = $this->folder . '/' . self::ARCHIVE;
        $tester = new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:create'));
        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $archive]));
        $restoreFolder = self::dataDir() . '/restore';

        if ($way === 'after setup') {
            (new Filesystem())->copy($archive, $restoreFolder . '/' . self::ARCHIVE);
            self::ensureKernelShutdown();
            $this->client = self::createClient();
            $later = self::input('Hein', 'Blöd');
            $later->email = self::LATER_EMAIL;
            self::storeMember($later);

            // The restore form as the setup offered it before the administrator existed.
            self::removeAdministrator();
            $offered = $this->client->request('GET', '/setup');
            self::assertResponseStatusCodeSame(200);
            $form = self::archiveForm($offered, self::ARCHIVE);

            AdminFixture::create($this->client);
            AdminFixture::withoutAdmin($this->client);
            $page = $this->client->request('GET', '/setup');
            self::assertResponseStatusCodeSame(404);
            self::assertStringNotContainsString(self::ARCHIVE, $page->text(''), 'The setup still offers the restore.');

            $this->client->submit($form);
            $this->runToEnd(LoginForm::followRedirects($this->client));

            self::assertSame(1, self::service(EntityManagerInterface::class)->getRepository(Admin::class)->count([]));
            self::stored(Member::class, ['email' => self::LATER_EMAIL]);

            return;
        }

        $this->freshInstallation();
        $restoreFolder = self::dataDir() . '/restore';
        $page = $this->client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);

        if ($way === 'folder') {
            (new Filesystem())->copy($archive, $restoreFolder . '/' . self::ARCHIVE);
            $page = $this->client->request('GET', '/setup');
            self::assertResponseStatusCodeSame(200);
        } else {
            $upload = $page->filter('input[type="file"]');
            self::assertGreaterThan(0, $upload->count(), 'The setup offers no upload of an archive.');
            $form = $upload->closest('form')?->form();
            self::assertInstanceOf(Form::class, $form);
            $field = $form[(string) $upload->attr('name')];
            self::assertInstanceOf(FileFormField::class, $field);
            $field->upload($archive);
            $this->client->submit($form);
            $page = LoginForm::followRedirects($this->client);
            $stored = glob($restoreFolder . '/*') ?: [];
            self::assertCount(1, $stored, 'The uploaded archive is not stored in the restore folder.');
            self::assertFileEquals($archive, $stored[0]);
        }

        if ($page->filter('[data-controller~="step-run"]')->count() === 0) {
            $this->client->submit(self::archiveForm($page, self::ARCHIVE));
            $page = LoginForm::followRedirects($this->client);
        }
        $this->runToEnd($page);

        self::assertSame('/login', $this->client->getRequest()->getPathInfo(), 'The restore does not lead to the login.');
        LoginForm::submit($this->client, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The administrator of the archive cannot log in.');
    }

    #[Test]
    public function HOST_14_RestoredModuleStylesWithoutProcesses(): void
    {
        if (function_exists('proc_open')) {
            self::runWithoutProcesses('HOST_14_RestoredModuleStylesWithoutProcesses', __FILE__);

            return;
        }

        self::fill();
        $module = self::writePackage(self::STYLED_MODULE, ['assets/styles.css' => self::STYLE . "\n"]);
        self::writeState(self::readState()->with(self::entry($module, true)));
        $archive = $this->folder . '/' . self::ARCHIVE;
        $tester = new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:create'));
        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $archive]));

        $this->freshInstallation();
        (new Filesystem())->copy($archive, self::dataDir() . '/restore/' . self::ARCHIVE);
        $page = $this->client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);
        if ($page->filter('[data-controller~="step-run"], [data-controller~="module-run"]')->count() === 0) {
            $this->client->submit(self::archiveForm($page, self::ARCHIVE));
            $page = LoginForm::followRedirects($this->client);
        }

        $named = false;
        for ($calls = 0; ($run = $page->filter('[data-controller~="step-run"], [data-controller~="module-run"]'))->count() > 0; ++$calls) {
            self::assertLessThan(self::MAX_CALLS, $calls, 'The restore does not end.');
            $form = $run->filter('form')->form();
            $url = (string) $run->attr('data-module-run-url-value');
            if (str_contains((string) $run->attr('data-controller'), 'module-run') && $url !== '') {
                $named = true;
                self::runRequest($url);
                $form->setValues(['ended' => '1']);
            }
            $this->client->submit($form);
            $page = LoginForm::followRedirects($this->client);
        }
        self::assertTrue($named, 'The restore page never named a run request.');
        self::assertSame('/login', $this->client->getRequest()->getPathInfo(), 'The restore does not lead to the login.');

        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $assets = self::getContainer()->get(AssetMapperInterface::class);
        self::assertInstanceOf(AssetMapperInterface::class, $assets);
        $path = $assets->getPublicPath(self::STYLED_MODULE . '/styles.css');
        self::assertNotNull($path, 'The style sheet of the restored module is not known.');
        $compiled = dirname(__DIR__, 2) . '/public' . $path;
        self::assertFileExists($compiled, 'The style sheet of the restored module is not compiled.');
        self::assertStringContainsString(self::STYLE, (string) file_get_contents($compiled));
        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(self::STYLE, (string) $this->client->getInternalResponse()->getContent());
    }

    /** Submits the form of the run in steps until the page no longer shows one. */
    private function runToEnd(Crawler $page): void
    {
        for ($calls = 0; ($run = $page->filter('[data-controller~="step-run"] form'))->count() > 0; ++$calls) {
            self::assertLessThan(self::MAX_CALLS, $calls, 'The restore does not end.');
            $this->client->submit($run->form());
            $page = LoginForm::followRedirects($this->client);
        }
    }

    /** The form that restores the archive of this name, with the archive chosen. */
    private static function archiveForm(Crawler $page, string $name): Form
    {
        $button = $page->filter(sprintf('button[value="%1$s"], input[type="submit"][value="%1$s"]', $name));
        if ($button->count() > 0) {
            return $button->form();
        }
        $forms = $page->filter('form')->reduce(static fn(Crawler $form): bool => str_contains($form->html(), $name));
        self::assertGreaterThan(0, $forms->count(), sprintf('The setup does not offer the archive %s.', $name));
        $form = $forms->first()->form();
        foreach ($form->all() as $field) {
            if ($field instanceof ChoiceFormField && in_array($name, $field->availableOptionValues(), true)) {
                $field->select($name);
            }
        }

        return $form;
    }
}
