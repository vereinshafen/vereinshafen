<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Module\ModuleRunRequest;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * Switching a module on the module page where no process can be started, as on shared hosting.
 *
 * The test runs itself again in a PHP with proc_open disabled. There the module page shows, while a switch is under
 * way, an element with data-controller "module-run": its value data-module-run-url-value is the address of the run
 * request (/system/modules/run/<token>, empty while no request is due), and its form reports the end of that request
 * and advances the switch. The test does what its Stimulus controller does: it hands the address to the run request,
 * as the front controller does, submits the form and repeats until the element is gone.
 */
#[SkipDatabaseRollback]
final class ModuleSwitchInBrowserTest extends ModuleTestCase
{
    private const int MAX_RUN_REQUESTS = 20;
    private const int CHILD_TIMEOUT = 120;
    private const string STYLE = '.alpha-in-browser { color: #654321; }';

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        foreach (['on', 'off', 'failing check'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('cases')]
    public function HOST_09_SwitchWithoutProcesses(string $case): void
    {
        if (function_exists('proc_open')) {
            self::runWithoutProcesses($case);

            return;
        }

        $client = self::createClient();
        $admin = AdminFixture::logIn($client);

        if ($case === 'failing check') {
            self::install(on: [], off: ['broken_service']);
            self::switchInBrowser(self::clientOf($admin), 'broken_service');

            $entry = self::readState()->modules['broken_service'];
            self::assertFalse($entry->enabled, 'The module that failed its check is on.');
            self::assertNotNull($entry->faulty, 'The module that failed its check is not marked faulty.');
            self::assertStringContainsString('fixture.not_there', $entry->faulty);

            return;
        }

        self::copyAlphaWithStyles(enabled: $case === 'off');
        self::switchInBrowser(self::clientOf($admin), 'alpha');

        $client = self::clientOf($admin);
        if ($case === 'on') {
            self::assertTrue(self::readState()->modules['alpha']->enabled, 'The module is not on.');
            $client->request('GET', '/alpha');
            self::assertResponseStatusCodeSame(200);
            $assets = self::getContainer()->get(AssetMapperInterface::class);
            self::assertInstanceOf(AssetMapperInterface::class, $assets);
            $path = $assets->getPublicPath('alpha/styles.css');
            self::assertNotNull($path, 'The style sheet of the module is not known.');
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(200);
            self::assertStringContainsString(self::STYLE, (string) $client->getInternalResponse()->getContent());

            return;
        }

        self::assertFalse(self::readState()->modules['alpha']->enabled, 'The module is still on.');
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(404);
    }

    /** Runs this case in a PHP that cannot start processes. */
    private static function runWithoutProcesses(string $case): void
    {
        $projectDir = dirname(__DIR__, 2);
        $child = new Process(
            [PHP_BINARY, '-d', 'disable_functions=proc_open', $projectDir . '/bin/phpunit', '--filter', 'HOST_09_SwitchWithoutProcesses@' . $case, __FILE__],
            $projectDir,
            timeout: self::CHILD_TIMEOUT,
        );
        $child->run();
        $output = $child->getOutput() . $child->getErrorOutput();
        self::assertTrue($child->isSuccessful(), "The run without processes failed:\n" . $output);
        self::assertStringContainsString('OK (1 test', $output, "The run without processes did not run this case:\n" . $output);
    }

    /** Uses the switch of the module on the module page, then makes the requests the page asks for until the switch is done. */
    private static function switchInBrowser(KernelBrowser $client, string $id): void
    {
        $page = $client->request('GET', '/system/modules');
        self::assertResponseStatusCodeSame(200);
        $module = $page->filter(sprintf('[data-module="%s"]', $id));
        self::assertCount(1, $module, sprintf('The page does not show the module "%s" once.', $id));
        $client->submit($module->filter('form')->form());
        self::assertResponseRedirects('/system/modules');

        for ($requests = 0; $requests < self::MAX_RUN_REQUESTS; ++$requests) {
            $page = $client->request('GET', '/system/modules');
            self::assertResponseStatusCodeSame(200);
            $run = $page->filter('[data-controller~="module-run"]');
            if ($run->count() === 0) {
                return;
            }
            $url = (string) $run->attr('data-module-run-url-value');
            if ($url !== '') {
                $path = (string) parse_url($url, PHP_URL_PATH);
                self::assertMatchesRegularExpression('~^/system/modules/run/[0-9a-f]+$~', $path);
                $databaseUrl = $_SERVER['DATABASE_URL'] ?? '';
                $response = ModuleRunRequest::handle(dirname(__DIR__, 2), ['DATABASE_URL' => is_string($databaseUrl) ? $databaseUrl : ''], basename($path));
                self::assertNotSame(404, $response->status, 'The run request refused the token the page named.');
            }
            $client->submit($run->filter('form')->form());
            self::assertResponseRedirects('/system/modules');
        }

        self::fail(sprintf('The switch was not done after %d run requests.', self::MAX_RUN_REQUESTS));
    }

    /** Alpha as a folder copied into the modules directory, with a style sheet. */
    private static function copyAlphaWithStyles(bool $enabled): void
    {
        self::setPackages('alpha');
        $folder = self::dataDir() . '/modules/alpha';
        $filesystem = new Filesystem();
        $source = (string) realpath($folder);
        $filesystem->remove($folder);
        $filesystem->mirror($source, $folder);
        $filesystem->dumpFile($folder . '/assets/styles.css', self::STYLE . "\n");
        self::writeState((new ModuleState())->with(self::entry('alpha', $enabled)));
    }

    /** A new client, which sees the modules switched on by now. */
    private static function clientOf(Admin $admin): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);

        return $client;
    }
}
