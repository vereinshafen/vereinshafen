<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\File\StoredFile;

/** A file that leaves with a mail. The rows are written by MailService with SQL; the entity is for reading. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core__mail_attachment')]
final class MailAttachment
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: MailMessage::class)]
        #[ORM\JoinColumn(name: 'message_id', nullable: false, onDelete: 'CASCADE')]
        private MailMessage $message,
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: StoredFile::class)]
        #[ORM\JoinColumn(name: 'file_id', nullable: false)]
        private StoredFile $file,
    ) {
    }

    public function getFile(): StoredFile
    {
        return $this->file;
    }
}
