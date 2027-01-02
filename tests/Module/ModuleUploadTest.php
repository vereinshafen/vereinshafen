<?php

namespace Vereinshafen\Tests\Module;

use Closure;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use ZipArchive;

final class ModuleUploadTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string REFUSED = 'Das hat nicht geklappt. Bitte prüfe die markierten Felder.';
    private const string NO_ZIP = 'Die Datei ist keine ZIP-Datei.';
    private const string NOT_ONE_FOLDER = 'Die ZIP-Datei muss genau einen Modulordner enthalten.';
    private const string PATH_LEAVES_FOLDER = 'Ein Pfad in der ZIP-Datei führt aus dem Ordner hinaus.';
    private const string FOLDER_TAKEN = 'Der Ordner "fixture" gehört schon zu etwas anderem.';

    #[Before]
    protected function emptyUploadsDirectory(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove(self::uploadsDirectory());
        $filesystem->mkdir(self::uploadsDirectory());
    }

    public function testHOST_01_NewModuleArrivesDisabled(): void
    {
        self::enableModules();
        $client = self::administratorClient();
        $client->request('GET', '/settings/modules');
        self::assertSelectorTextContains('.page-body', 'Es ist noch kein Modul installiert.');
        self::assertSelectorNotExists('table');

        self::upload($client, self::zip(self::moduleEntries('fixture-v1', 'module-fixture-1.0.0')));

        self::assertResponseRedirects('/settings/modules');
        $client->followRedirect();
        self::assertSelectorTextContains('table', 'fixture');
        self::assertSelectorExists('input[role="switch"]:not(:checked)');
        self::assertSame(self::moduleEntries('fixture-v1', 'fixture'), self::filesIn('fixture'));
        self::assertSame('[]', file_get_contents(self::modulesDirectory() . '/enabled.json'));
    }

    public function testHOST_01_UploadReplacesFolder(): void
    {
        self::copyModule('fixture-v1');
        file_put_contents(self::modulesDirectory() . '/fixture/only-v1.txt', 'Fassung 1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        self::upload($client, self::zip(self::moduleEntries('fixture-v2', 'fixture-2.0.0')));

        self::assertResponseRedirects('/settings/modules');
        $folderNames = array_values(array_diff((array) scandir(self::modulesDirectory()), ['.', '..']));
        self::assertSame(['enabled.json', 'fixture'], $folderNames);
        self::assertSame(self::moduleEntries('fixture-v2', 'fixture'), self::filesIn('fixture'));
        self::assertSame('["fixture"]', file_get_contents(self::modulesDirectory() . '/enabled.json'));
    }

    /**
     * @return iterable<string, array{Closure(): string}>
     */
    public static function filesThatAreNoZip(): iterable
    {
        yield 'text' => [static fn (): string => 'Das ist kein Modul.'];
        yield 'empty file' => [static fn (): string => ''];
        yield 'first half of a ZIP' => [static function (): string {
            $zip = (string) file_get_contents(self::zip(self::moduleEntries('fixture-v1', 'fixture')));

            return substr($zip, 0, intdiv(strlen($zip), 2));
        }];
    }

    /**
     * @param Closure(): string $content
     */
    #[DataProvider('filesThatAreNoZip')]
    public function testHOST_02_NoZip(Closure $content): void
    {
        $file = self::uploadsDirectory() . '/modul.zip';
        file_put_contents($file, $content());

        self::assertRefusedWithoutChange(self::administratorClient(), $file, self::NO_ZIP);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function archivesWithoutOneModuleFolder(): iterable
    {
        yield 'two top folders' => [self::moduleEntries('fixture-v1', 'a') + self::moduleEntries('fixture-v1', 'b')];
        yield 'loose file beside the module folder' => [
            self::moduleEntries('fixture-v1', 'fixture') + ['LIESMICH.txt' => 'Ein Modul']
        ];
    }

    /**
     * @param array<string, string> $entries
     */
    #[DataProvider('archivesWithoutOneModuleFolder')]
    public function testHOST_02_MoreThanOneModuleFolder(array $entries): void
    {
        self::assertRefusedWithoutChange(self::administratorClient(), self::zip($entries), self::NOT_ONE_FOLDER);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function unusableComposerJsons(): iterable
    {
        $usable = self::moduleEntries('fixture-v1', 'fixture')['fixture/composer.json'];
        $changed = static function (array $change) use ($usable): string {
            $composerJson = json_decode($usable, true, flags: JSON_THROW_ON_ERROR);

            return json_encode(array_replace_recursive($composerJson, $change), JSON_THROW_ON_ERROR);
        };

        yield 'missing' => [null, 'Die Datei composer.json fehlt.'];
        yield 'no JSON' => ['{"type": ', 'Die Datei composer.json enthält kein gültiges JSON.'];
        yield 'another type' => [
            $changed(['type' => 'library']),
            'Der "type" in der composer.json ist nicht "vereinshafen-module".'
        ];
        yield 'no id' => [
            $changed(['extra' => ['vereinshafen' => ['id' => null]]]),
            'In der composer.json fehlt unter extra.vereinshafen.id eine gültige Kennung'
        ];
        yield 'no bundle' => [
            $changed(['extra' => ['vereinshafen' => ['bundle' => null]]]),
            'In der composer.json fehlt unter extra.vereinshafen.bundle die Bundle-Klasse.'
        ];
        yield 'no psr-4' => [
            $changed(['autoload' => ['psr-4' => null]]),
            'In der composer.json fehlt autoload.psr-4.'
        ];
    }

    #[DataProvider('unusableComposerJsons')]
    public function testHOST_02_NoUsableComposerJson(?string $composerJson, string $reason): void
    {
        $entries = self::moduleEntries('fixture-v1', 'fixture');
        if ($composerJson === null) {
            unset($entries['fixture/composer.json']);
        } else {
            $entries['fixture/composer.json'] = $composerJson;
        }

        self::assertRefusedWithoutChange(self::administratorClient(), self::zip($entries), $reason);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}> ZIP entries and the reason they are refused
     */
    public static function modulesThatDoNotFit(): iterable
    {
        $withVersion = static function (?string $constraint): array {
            $entries = self::moduleEntries('fixture-v2', 'fixture');
            $composerJson = json_decode($entries['fixture/composer.json'], true, flags: JSON_THROW_ON_ERROR);
            unset($composerJson['extra']['vereinshafen']['require']);
            if ($constraint !== null) {
                $composerJson['extra']['vereinshafen']['require'] = $constraint;
            }
            $entries['fixture/composer.json'] = json_encode($composerJson, JSON_THROW_ON_ERROR);

            return $entries;
        };
        $withoutVendor = static fn (string $name): bool => !str_starts_with($name, 'packages/vendor/');

        yield 'another version' => [$withVersion('^1.0'), 'Das Modul braucht Vereinshafen ^1.0, installiert ist'];
        yield 'no version' => [$withVersion(null), 'extra.vereinshafen.require'];
        yield 'no constraint' => [$withVersion('neueste'), 'Die Versionsangabe "neueste" des Moduls ist ungültig.'];
        yield 'packages missing' => [
            array_filter(self::moduleEntries('packages', 'packages'), $withoutVendor, ARRAY_FILTER_USE_KEY),
            'Dem Modul fehlen seine Pakete (Ordner „vendor“).'
        ];
    }

    /**
     * @param array<string, string> $entries
     */
    #[DataProvider('modulesThatDoNotFit')]
    public function testHOST_02_ModuleThatDoesNotFit(array $entries, string $reason): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        self::assertRefusedWithoutChange(self::administratorClient(), self::zip($entries), $reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesLeavingTheFolder(): iterable
    {
        yield 'fixture/../x' => ['fixture/../x'];
        yield '/x' => ['/x'];
        yield 'fixture\\x' => ['fixture\\x'];
        yield 'C:/x' => ['C:/x'];
    }

    #[DataProvider('namesLeavingTheFolder')]
    public function testHOST_02_PathLeavesFolder(string $name): void
    {
        $entries = self::moduleEntries('fixture-v1', 'fixture') + [$name => 'ausgebrochen'];

        self::assertRefusedWithoutChange(self::administratorClient(), self::zip($entries), self::PATH_LEAVES_FOLDER);
        foreach (['/x', dirname(self::modulesDirectory()) . '/x', self::modulesDirectory() . '/x'] as $outside) {
            self::assertFileDoesNotExist($outside);
        }
    }

    /**
     * @return iterable<string, array{Closure(KernelBrowser, Form): void, string}>
     */
    public static function uploadsLargerThanServerAccepts(): iterable
    {
        yield 'file over upload_max_filesize' => [
            static function (KernelBrowser $client, Form $form): void {
                $file = new UploadedFile('/does/not/exist', 'modul.zip', 'application/zip', UPLOAD_ERR_INI_SIZE, true);
                $client->request('POST', $form->getUri(), $form->getPhpValues(), ['upload' => ['archive' => $file]]);
            },
            'The file is too large. Allowed maximum size is {{ limit }} {{ suffix }}.'
        ];
        yield 'body over post_max_size' => [
            static function (KernelBrowser $client, Form $form): void {
                $contentLength = (string) (ini_parse_quantity((string) ini_get('post_max_size')) + 1);
                $client->request('POST', $form->getUri(), [], [], ['CONTENT_LENGTH' => $contentLength]);
            },
            'The uploaded file was too large. Please try to upload a smaller file.'
        ];
    }

    /**
     * @param Closure(KernelBrowser, Form): void $post
     */
    #[DataProvider('uploadsLargerThanServerAccepts')]
    public function testHOST_02_LargerThanServerAccepts(Closure $post, string $message): void
    {
        $client = self::administratorClient();
        $form = self::uploadForm($client);
        $translated = self::getContainer()->get(TranslatorInterface::class)->trans($message, [], 'validators', 'de');
        // Symfony's sentence up to the limit it names.
        $sentence = trim(explode('{{', $translated)[0]);
        $before = self::modulesFolderContent();

        $post($client, $form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="upload"]', $sentence);
        self::assertSame($before, self::modulesFolderContent());
    }

    public function testHOST_02_FolderNameTaken(): void
    {
        mkdir(self::modulesDirectory() . '/fixture');
        file_put_contents(self::modulesDirectory() . '/fixture/notiz.txt', 'Kein Modul');
        $archive = self::zip(self::moduleEntries('fixture-v1', 'fixture'));

        self::assertRefusedWithoutChange(self::administratorClient(), $archive, self::FOLDER_TAKEN);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function originsOfAnotherSite(): iterable
    {
        yield 'no origin' => [null];
        yield 'Origin: https://evil.example' => ['https://evil.example'];
    }

    #[DataProvider('originsOfAnotherSite')]
    public function testHOST_02_RequestFromAnotherSite(?string $origin): void
    {
        $client = self::administratorClient();
        $form = self::uploadForm($client);
        self::attach($form, self::zip(self::moduleEntries('fixture-v1', 'fixture')));
        // No page before: the request carries no Referer of the page either.
        $client->getHistory()->clear();
        $before = self::modulesFolderContent();

        if ($origin === null) {
            $client->setServerParameters([]);
        }

        $client->submit($form, [], $origin === null ? [] : ['HTTP_ORIGIN' => $origin]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, self::modulesFolderContent());
    }

    private static function uploadForm(KernelBrowser $client): Form
    {
        return $client->request('GET', '/settings/modules')->selectButton('Hochladen')->form();
    }

    private static function attach(Form $form, string $file): void
    {
        $archive = $form['upload[archive]'];
        self::assertInstanceOf(FileFormField::class, $archive);
        $archive->upload($file);
    }

    private static function upload(KernelBrowser $client, string $file): void
    {
        $form = self::uploadForm($client);
        self::attach($form, $file);
        $client->submit($form);
    }

    /**
     * Uploads the file and checks it is refused with the reason and that the modules
     * folder is as it was.
     */
    private static function assertRefusedWithoutChange(KernelBrowser $client, string $file, string $reason): void
    {
        $form = self::uploadForm($client);
        self::attach($form, $file);
        $before = self::modulesFolderContent();

        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="upload"] .alert-danger', self::REFUSED);
        self::assertSelectorTextContains('form[name="upload"]', $reason);
        self::assertSame($before, self::modulesFolderContent());
    }

    /**
     * The files of a module of tests/Module/fixtures, as ZIP entries under the top folder.
     *
     * @return array<string, string> entry name => content, sorted by name
     */
    private static function moduleEntries(string $fixture, string $topFolder): array
    {
        $folder = __DIR__ . '/fixtures/' . $fixture;
        $entries = [];
        $directory = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($directory);
        foreach ($files as $file) {
            $name = $topFolder . substr((string) $file, strlen($folder));
            $entries[$name] = (string) file_get_contents((string) $file);
        }
        ksort($entries);

        return $entries;
    }

    /**
     * @param array<string, string> $entries entry name => content
     *
     * @return string the path of the ZIP file
     */
    private static function zip(array $entries): string
    {
        $path = self::uploadsDirectory() . '/' . bin2hex(random_bytes(8)) . '.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL));
        foreach ($entries as $name => $content) {
            self::assertTrue($zip->addFromString($name, $content));
        }
        self::assertTrue($zip->close());

        return $path;
    }

    /**
     * @return array<string, string> the files of a folder in the modules folder, as from moduleEntries()
     */
    private static function filesIn(string $folderName): array
    {
        $files = [];
        foreach (self::modulesFolderContent() as $path => $content) {
            if (str_starts_with($path, $folderName . '/') && $content !== null) {
                $files[$path] = $content;
            }
        }

        return $files;
    }

    /**
     * @return array<string, ?string> every path in the modules folder, also hidden ones,
     *                                with its content; null for a folder
     */
    private static function modulesFolderContent(): array
    {
        $root = self::modulesDirectory();
        $content = [];
        $paths = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($paths as $path) {
            $relative = substr((string) $path, strlen($root) + 1);
            $content[$relative] = is_dir((string) $path) ? null : (string) file_get_contents((string) $path);
        }
        ksort($content);

        return $content;
    }

    private static function uploadsDirectory(): string
    {
        return sys_get_temp_dir() . '/vereinshafen-uploads';
    }
}
