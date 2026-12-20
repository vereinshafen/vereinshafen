<?php

namespace Vereinshafen\MassMail;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\StoredFile;

/** The files of a draft. They leave with every mail of the mailing; the storage keeps them under the owner "mass_mail". */
#[Autoconfigure(public: true)]
final readonly class MailingAttachments
{
    public const int MAX_FILES = 10;
    public const int MAX_BYTES = 10 * 1024 * 1024;

    private const string OWNER = 'mass_mail';

    public function __construct(
        private Connection $connection,
        private FileStorage $storage,
    ) {
    }

    /**
     * Attaches what fits, in this order.
     *
     * @param list<UploadedFile> $files
     *
     * @return list<RefusedAttachment>
     */
    public function attach(int $mailingId, array $files): array
    {
        /** @var array<int, RefusedAttachment> $refused by the position of the file */
        $refused = [];
        /** @var array<int, StoredFile> $stored */
        $stored = [];
        $isDraft = $this->state($mailingId) === MailingState::Draft->value;
        foreach ($files as $position => $file) {
            $name = $file->getClientOriginalName();
            $reason = match (true) {
                !$isDraft => AttachmentRefusal::NotADraft,
                $file->getError() === UPLOAD_ERR_INI_SIZE, $file->getError() === UPLOAD_ERR_FORM_SIZE => AttachmentRefusal::TooLarge,
                !$file->isValid() => AttachmentRefusal::Failed,
                default => null,
            };
            if ($reason === null) {
                $size = $file->getSize();
                $reason = match (true) {
                    $size === 0 => AttachmentRefusal::Empty,
                    $size > self::MAX_BYTES => AttachmentRefusal::TooLarge,
                    default => null,
                };
            }
            if ($reason === null) {
                try {
                    $stored[$position] = $this->storage->store(self::OWNER, $file);
                } catch (Throwable) {
                    $reason = AttachmentRefusal::Failed;
                }
            }
            if ($reason !== null) {
                $refused[$position] = new RefusedAttachment($name, $reason);
            }
        }

        $unlinked = $stored;
        if ($stored !== []) {
            $this->connection->beginTransaction();
            try {
                // The lock comes first; the numbers are read after it, from what the draft holds now.
                $state = $this->connection->fetchOne('SELECT state FROM mass_mail__mailing WHERE id = ? FOR UPDATE', [$mailingId]);
                if ($state === MailingState::Draft->value) {
                    /** @var array{n: int|string, bytes: int|string|null} $held */
                    $held = $this->connection->fetchAssociative('SELECT COUNT(*) AS n, SUM(f.size) AS bytes FROM mass_mail__attachment a JOIN core__file f ON f.id = a.file_id WHERE a.mailing_id = ?', [$mailingId]);
                    $count = (int) $held['n'];
                    $bytes = (int) $held['bytes'];
                    foreach ($stored as $position => $file) {
                        $name = $file->getOriginalName();
                        if ($count >= self::MAX_FILES) {
                            $refused[$position] = new RefusedAttachment($name, AttachmentRefusal::TooMany);
                        } elseif ($bytes + $file->getSize() > self::MAX_BYTES) {
                            $refused[$position] = new RefusedAttachment($name, AttachmentRefusal::TooLarge);
                        } else {
                            $this->connection->insert('mass_mail__attachment', ['mailing_id' => $mailingId, 'file_id' => $file->getId()]);
                            ++$count;
                            $bytes += $file->getSize();
                            unset($unlinked[$position]);
                        }
                    }
                } else {
                    foreach ($stored as $position => $file) {
                        $refused[$position] = new RefusedAttachment($file->getOriginalName(), AttachmentRefusal::NotADraft);
                    }
                }
                $this->connection->commit();
            } catch (Throwable $exception) {
                $this->connection->rollBack();
                $this->deleteFiles($stored);

                throw $exception;
            }
        }
        $this->deleteFiles($unlinked);
        ksort($refused);

        return array_values($refused);
    }

    /** @return bool false: not attached, or the mailing is no draft any more */
    public function detach(int $mailingId, int $fileId): bool
    {
        $this->connection->beginTransaction();
        try {
            $state = $this->connection->fetchOne('SELECT state FROM mass_mail__mailing WHERE id = ? FOR UPDATE', [$mailingId]);
            $removed = $state === MailingState::Draft->value
                ? $this->connection->executeStatement('DELETE FROM mass_mail__attachment WHERE mailing_id = ? AND file_id = ?', [$mailingId, $fileId])
                : 0;
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }
        if ($removed === 0) {
            return false;
        }
        $this->storage->delete($fileId);

        return true;
    }

    /** @return list<StoredFile> in the order they were attached */
    public function of(int $mailingId): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn('SELECT file_id FROM mass_mail__attachment WHERE mailing_id = ? ORDER BY file_id', [$mailingId]);

        return array_map(fn(int|string $id): StoredFile => $this->storage->get((int) $id), $ids);
    }

    /** @param array<int, StoredFile> $files */
    private function deleteFiles(array $files): void
    {
        foreach ($files as $file) {
            $this->storage->delete((int) $file->getId());
        }
    }

    private function state(int $mailingId): mixed
    {
        return $this->connection->fetchOne('SELECT state FROM mass_mail__mailing WHERE id = ?', [$mailingId]);
    }
}
