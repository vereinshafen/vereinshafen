<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Finance\Category\Category;

#[ORM\Entity]
#[ORM\Table(name: 'finance__booking_part')]
#[ORM\Index(name: 'idx_finance__booking_part_booking', columns: ['booking_id'])]
#[ORM\Index(name: 'idx_finance__booking_part_area', columns: ['area_id'])]
#[ORM\Index(name: 'idx_finance__booking_part_category', columns: ['category_id'])]
final class BookingPart
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'parts')]
        #[ORM\JoinColumn(name: 'booking_id', nullable: false, onDelete: 'CASCADE')]
        private Booking $booking,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'area_id', nullable: false)]
        private Area $area,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'category_id', nullable: true)]
        private ?Category $category,
        #[ORM\Column(name: 'amount_cents', type: 'bigint')]
        private int $amountCents,
    ) {
    }

    public function dropCategory(): void
    {
        $this->category = null;
    }

    public function getArea(): Area
    {
        return $this->area;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }
}
