<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\ModuleCheckFailedException;
use Vereinshafen\Core\Module\ModuleProcess;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;

final class ModuleProcessTest extends ModuleTestCase
{
    /** @return iterable<string, array{string, string|null}> */
    public static function modules(): iterable
    {
        yield 'healthy' => ['alpha', null];
        yield 'service with a missing reference' => ['broken_service', 'fixture.not_there'];
        yield 'template that cannot be compiled' => ['broken_template', 'fixture_filter_that_does_not_exist'];
        yield 'class PHP cannot compile' => ['broken_fatal', 'BrokenFatalBundle'];
    }

    /** @param string|null $cause what the message has to name; null: the check passes */
    #[Test]
    #[DataProvider('modules')]
    public function MOD_05_StartCheckFindsBrokenModules(string $id, ?string $cause): void
    {
        $candidate = self::install(on: [], off: [$id])->with(self::entry($id));
        $kernel = self::bootKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);

        $failure = null;
        try {
            $process->check($candidate);
        } catch (ModuleCheckFailedException $caught) {
            $failure = $caught;
        }

        $cacheDir = $kernel->cacheDirFor($candidate);
        if ($cause === null) {
            self::assertNull($failure, 'A healthy module failed the check: ' . $failure?->getMessage());
            self::assertDirectoryExists($cacheDir, 'The check did not build the cache.');

            return;
        }
        self::assertNotNull($failure, 'The check passed a broken module.');
        self::assertStringContainsString($cause, $failure->getMessage());
        self::assertStringNotContainsString('#0 ', $failure->getMessage(), 'The message holds a stack trace.');
        self::assertDirectoryDoesNotExist($cacheDir, 'The failed check left its cache behind.');
    }

    #[Test]
    public function MOD_05_CheckKeepsTheDirectoryOfTheLiveSet(): void
    {
        $live = self::install(on: ['broken_service']);
        $kernel = self::bootKernel(['withoutModules' => true]);
        self::assertInstanceOf(TestKernel::class, $kernel);
        $directory = $kernel->cacheDirFor($live);
        (new Filesystem())->dumpFile($directory . '/live', 'in use');
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);

        try {
            $process->check($live);
            self::fail('The check passed a broken module.');
        } catch (ModuleCheckFailedException) {
            self::assertFileExists($directory . '/live', 'The check deleted the directory of the live set.');
        }
    }

    /** @return iterable<string, array{string, string, list<string>, string}> */
    public static function brokenTemplates(): iterable
    {
        yield 'key of another module' => ['other.greeting', 'greeting.body.txt', ['nickname'], 'other.greeting'];
        yield 'missing file' => ['broken_mail.greeting', 'not_there.txt', ['nickname'], 'not_there.txt'];
        yield 'undeclared placeholder' => ['broken_mail.greeting', 'greeting.body.txt', [], 'nickname'];
        yield 'placeholder with spaces' => ['broken_mail.greeting', 'spaced.body.txt', ['nickname'], '" nickname "'];
    }

    /**
     * @param list<string> $placeholders
     * @param string       $cause        what the message has to name
     */
    #[Test]
    #[DataProvider('brokenTemplates')]
    public function MAIL_02_StartCheckFindsBrokenTemplates(string $key, string $bodyFile, array $placeholders, string $cause): void
    {
        $state = self::install(on: []);
        $candidate = $state->with(self::entry(self::writePackage('broken_mail', self::mailModule($key, $bodyFile, $placeholders))));
        self::bootKernel();
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);

        $failure = null;
        try {
            $process->check($candidate);
        } catch (ModuleCheckFailedException $caught) {
            $failure = $caught;
        }

        self::assertNotNull($failure, 'The check passed a module with a broken mail template.');
        self::assertStringContainsString('[mail]', $failure->getMessage());
        self::assertStringContainsString($cause, $failure->getMessage());
    }

    /**
     * The files of a module with one mail template, for writePackage().
     *
     * @param list<string> $placeholders
     *
     * @return array<string, string>
     */
    private static function mailModule(string $key, string $bodyFile, array $placeholders): array
    {
        // Used once: a class stays loaded until the last test has run.
        $name = 'Mail' . bin2hex(random_bytes(6));
        $namespace = 'Vereinshafen\Fixture\\' . $name;

        return [
            'composer.json' => json_encode([
                'name' => 'fixture/' . strtolower($name),
                'type' => 'vereinshafen-module',
                'version' => '1.0.0',
                'autoload' => ['psr-4' => [$namespace . '\\' => 'src/']],
                'extra' => ['vereinshafen' => ['module' => $namespace . '\MailModule']],
            ], JSON_THROW_ON_ERROR),
            'mail/greeting.subject.txt' => 'Moin',
            'mail/greeting.body.txt' => 'Hallo {{nickname}}',
            'mail/spaced.body.txt' => 'Hallo {{ nickname }}',
            'src/MailBundle.php' => sprintf(
                "<?php\n\nnamespace %s;\n\nfinal class MailBundle extends \\Vereinshafen\\Core\\Module\\AbstractModuleBundle\n{\n}\n",
                $namespace
            ),
            'src/MailModule.php' => sprintf(
                <<<'PHP'
                    <?php

                    namespace %s;

                    final class MailModule extends \Vereinshafen\Core\Tests\Support\FixtureModule
                    {
                        public function id(): string
                        {
                            return 'broken_mail';
                        }

                        public function bundle(): string
                        {
                            return MailBundle::class;
                        }

                        public function mailTemplates(): array
                        {
                            $mail = dirname(__DIR__) . '/mail/';

                            return [new \Vereinshafen\Core\Mail\MailTemplateDefinition(%s, 'module.name', $mail . 'greeting.subject.txt', $mail . %s, %s)];
                        }
                    }

                    PHP,
                $namespace,
                var_export($key, true),
                var_export($bodyFile, true),
                var_export($placeholders, true)
            ),
        ];
    }
}
