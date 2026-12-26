<?php

namespace Vereinshafen\MassMail;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use Vereinshafen\Core\Access\Actor;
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
        private EntityManagerInterface $entityManager,
        private FileStorage $storage,
        private Actor $actor,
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
        $this->actor->require(MassMailModule::SEND);
        /** @var array<int, RefusedAttachment> $refused by the position of the file */
        $refused = [];
        /** @var array<int, StoredFile> $stored */
        $stored = [];
        $isDraft = $this->state($mailingId, false) === MailingState::Draft;
        foreach ($files as $position => $file) {
            $name = $file->getClientOriginalName();
            $reason = match (true) {
                !$isDraft => AttachmentRefusal::NotADraft,
                $file->getError() === UPLOAD_ERR_INI_SIZE => AttachmentRefusal::TooLarge,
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
            $this->entityManager->getConnection()->beginTransaction();
            try {
                // The lock comes first; the numbers are read after it, from what the draft holds now.
                if ($this->state($mailingId, true) === MailingState::Draft) {
                    /** @var array{n: int|string, bytes: int|string|null} $held */
                    $held = $this->entityManager->createQuery('SELECT COUNT(a.file) AS n, SUM(f.size) AS bytes FROM ' . MailingAttachment::class . ' a JOIN a.file f WHERE a.mailing = :id')
                        ->setParameter('id', $mailingId)
                        ->getSingleResult();
                    $count = (int) $held['n'];
                    $bytes = (int) $held['bytes'];
                    foreach ($stored as $position => $file) {
                        $name = $file->getOriginalName();
                        if ($count >= self::MAX_FILES) {
                            $refused[$position] = new RefusedAttachment($name, AttachmentRefusal::TooMany);
                        } elseif ($bytes + $file->getSize() > self::MAX_BYTES) {
                            $refused[$position] = new RefusedAttachment($name, AttachmentRefusal::TooLarge);
                        } else {
                            $this->entityManager->persist(new MailingAttachment($this->entityManager->getReference(Mailing::class, $mailingId) ?? throw new LogicException('The locked mailing is gone.'), $file));
                            $this->entityManager->flush();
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
                $this->entityManager->getConnection()->commit();
            } catch (Throwable $exception) {
                $this->entityManager->getConnection()->rollBack();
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
        $this->actor->require(MassMailModule::SEND);
        $this->entityManager->getConnection()->beginTransaction();
        try {
            $removed = $this->state($mailingId, true) === MailingState::Draft
                ? (int) $this->entityManager->createQuery('DELETE ' . MailingAttachment::class . ' a WHERE a.mailing = :mailing AND a.file = :file')
                    ->setParameter('mailing', $mailingId)
                    ->setParameter('file', $fileId)
                    ->execute()
                : 0;
            $this->entityManager->getConnection()->commit();
        } catch (Throwable $exception) {
            $this->entityManager->getConnection()->rollBack();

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
        /** @var list<array{id: int|string}> $rows */
        $rows = $this->entityManager->createQuery('SELECT IDENTITY(a.file) AS id FROM ' . MailingAttachment::class . ' a WHERE a.mailing = :id ORDER BY id')
            ->setParameter('id', $mailingId)
            ->getArrayResult();

        return array_map(fn(array $row): StoredFile => $this->storage->get((int) $row['id']), $rows);
    }

    /** @param array<int, StoredFile> $files */
    private function deleteFiles(array $files): void
    {
        foreach ($files as $file) {
            $this->storage->delete((int) $file->getId());
        }
    }

    /** Read as a scalar, so that it is the state in the database and not that of a managed entity; locked inside a transaction. */
    private function state(int $mailingId, bool $lock): ?MailingState
    {
        $query = $this->entityManager->createQuery('SELECT m.state AS state FROM ' . Mailing::class . ' m WHERE m.id = :id')->setParameter('id', $mailingId);
        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }
        $state = $query->getArrayResult()[0]['state'] ?? null;

        return $state instanceof MailingState ? $state : (is_string($state) ? MailingState::tryFrom($state) : null);
    }
}
