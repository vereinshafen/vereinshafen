<?php

namespace Vereinshafen\Core\File;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use Throwable;
use Vereinshafen\Core\Kernel;

/**
 * Uploaded files outside the web root: content under <data dir>/files/<owner>/<random name>, one row per file.
 * The storage never serves a file; the owner delivers it after its own rights check.
 */
#[Autoconfigure(public: true)]
final readonly class FileStorage
{
    private const int NAME_LENGTH = 255;

    public function __construct(
        private EntityManagerInterface $entities,
        private Connection $connection,
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    /** An UploadedFile is moved, a string is the path of a file that is copied. */
    public function store(string $owner, UploadedFile|string $source): StoredFile
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $owner) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is no module id.', $owner));
        }
        $name = self::cleanName($source instanceof UploadedFile ? $source->getClientOriginalName() : basename($source));
        $storedName = bin2hex(random_bytes(16));
        $directory = $this->directory($owner);
        $path = $directory . '/' . $storedName;

        (new Filesystem())->mkdir($directory);
        if ($source instanceof UploadedFile) {
            $source->move($directory, $storedName);
        } else {
            (new Filesystem())->copy($source, $path, true);
        }

        try {
            $hash = hash_file('sha256', $path);
            $size = filesize($path);
            if ($hash === false || $size === false) {
                throw new FileUnavailableException('The stored file cannot be read.');
            }
            $file = new StoredFile(
                $owner,
                $name,
                $storedName,
                MimeTypes::getDefault()->guessMimeType($path) ?? 'application/octet-stream',
                $size,
                $hash,
                new DateTimeImmutable('now', new DateTimeZone('UTC')),
            );
            $this->entities->persist($file);
            $this->entities->flush();
        } catch (Throwable $e) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $e;
        }

        return $file;
    }

    /** @throws FileUnavailableException no such id */
    public function get(int $id): StoredFile
    {
        return $this->entities->find(StoredFile::class, $id)
            ?? throw new FileUnavailableException(sprintf('No file with the id %d.', $id));
    }

    /**
     * @return resource the caller closes it
     *
     * @throws FileUnavailableException missing, unreadable or another size than stored
     */
    public function open(int $id)
    {
        $file = $this->get($id);
        $path = $this->path($file);
        $stream = is_file($path) ? @fopen($path, 'rb') : false;
        if ($stream === false) {
            throw new FileUnavailableException(sprintf('The file %d is missing or cannot be read.', $id));
        }
        $stat = fstat($stream);
        if ($stat === false || $stat['size'] !== $file->getSize()) {
            fclose($stream);

            throw new FileUnavailableException(sprintf('The file %d has another size than stored.', $id));
        }

        return $stream;
    }

    /**
     * Removes the row, then the content; does nothing for an unknown id. The caller has removed its references and committed.
     *
     * @throws LogicException inside a transaction
     */
    public function delete(int $id): void
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('A file is deleted after the commit, not inside a transaction.');
        }
        $file = $this->entities->find(StoredFile::class, $id);
        if ($file === null) {
            return;
        }
        $path = $this->path($file);
        $this->connection->executeStatement('DELETE FROM core__file WHERE id = ?', [$id]);
        $this->entities->detach($file);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function path(StoredFile $file): string
    {
        return $this->directory($file->getOwner()) . '/' . $file->getStoredName();
    }

    private function directory(string $owner): string
    {
        return $this->kernel->dataDir() . '/files/' . $owner;
    }

    /** The base name after / and \, valid UTF-8, without control characters; never empty. */
    private static function cleanName(string $name): string
    {
        $name = mb_scrub($name, 'UTF-8');
        $parts = preg_split('~[/\\\\]~', $name);
        $name = is_array($parts) ? (string) end($parts) : $name;
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $name));
        $name = mb_substr($name, 0, self::NAME_LENGTH);

        return $name === '' ? 'Datei' : $name;
    }
}
