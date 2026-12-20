<?php

namespace Vereinshafen\Finance\Receipt;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Finance\Booking\Booking;

/** A file attached to a booking. */
#[ORM\Entity]
#[ORM\Table(name: 'finance__receipt')]
#[ORM\Index(name: 'idx_finance__receipt_booking', columns: ['booking_id'])]
#[ORM\UniqueConstraint(name: 'uniq_finance__receipt_file', columns: ['file_id'])]
final class Receipt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Booking::class, inversedBy: 'receipts')]
        #[ORM\JoinColumn(name: 'booking_id', nullable: false)]
        private Booking $booking,
        #[ORM\ManyToOne(targetEntity: StoredFile::class)]
        #[ORM\JoinColumn(name: 'file_id', nullable: false)]
        private StoredFile $file,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getFile(): StoredFile
    {
        return $this->file;
    }
}
