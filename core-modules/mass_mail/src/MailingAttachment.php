<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\File\StoredFile;

/** A file that leaves with every mail of a mailing. The rows are written by MailingAttachments with SQL; the entity is for the schema. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'mass_mail__attachment')]
#[ORM\Index(name: 'idx_mass_mail__attachment_file', columns: ['file_id'])]
final class MailingAttachment
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Mailing::class)]
        #[ORM\JoinColumn(name: 'mailing_id', nullable: false, onDelete: 'CASCADE')]
        private Mailing $mailing,
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: StoredFile::class)]
        #[ORM\JoinColumn(name: 'file_id', nullable: false)]
        private StoredFile $file,
    ) {
    }
}
