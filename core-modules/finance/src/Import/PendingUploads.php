<?php

namespace Vereinshafen\Finance\Import;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Kernel;

/** The folders of uploads that wait for their preview: <data dir>/import/<token>/ with the file and note.json. */
final readonly class PendingUploads
{
    private const int MAX_AGE_SECONDS = 86400;

    public function __construct(#[Autowire(service: 'kernel')] private Kernel $kernel)
    {
    }

    /** @return string the token */
    public function keep(int $accountId, string $fileName, string $principalKey, string $path): string
    {
        $this->removeOld();
        $token = bin2hex(random_bytes(16));
        $name = trim((string) preg_replace('/[^\w. -]/u', '_', basename($fileName)));
        $name = $name === '' ? 'upload' : $name;
        $directory = $this->directory($token);
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        $filesystem->copy($path, $directory . '/' . $name, true);
        file_put_contents($directory . '/note.json', json_encode(['account' => $accountId, 'fileName' => $fileName, 'file' => $name, 'principal' => $principalKey, 'time' => time()], JSON_THROW_ON_ERROR));

        return $token;
    }

    /**
     * @return array{accountId: int, fileName: string, path: string}
     *
     * @throws InvalidArgumentException the token is unknown or belongs to another principal
     */
    public function find(string $token, string $principalKey): array
    {
        $note = preg_match('/^[0-9a-f]{32}$/', $token) === 1 ? @file_get_contents($this->directory($token) . '/note.json') : false;
        $data = $note === false ? null : json_decode($note, true);
        if (!is_array($data) || ($data['principal'] ?? null) !== $principalKey) {
            throw new InvalidArgumentException('Unknown upload.');
        }

        return ['accountId' => (int) $data['account'], 'fileName' => (string) $data['fileName'], 'path' => $this->directory($token) . '/' . $data['file']];
    }

    public function remove(string $token): void
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) === 1) {
            (new Filesystem())->remove($this->directory($token));
        }
    }

    private function removeOld(): void
    {
        $base = $this->kernel->dataDir() . '/import';
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $time = @filemtime($directory);
            if ($time !== false && $time < time() - self::MAX_AGE_SECONDS) {
                (new Filesystem())->remove($directory);
            }
        }
    }

    private function directory(string $token): string
    {
        return $this->kernel->dataDir() . '/import/' . $token;
    }
}
