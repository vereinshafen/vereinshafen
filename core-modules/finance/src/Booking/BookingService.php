<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Listing\BulkResult;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Log\BookingLog;
use Vereinshafen\Finance\Log\LogAction;
use Vereinshafen\Finance\Receipt\Receipt;
use Vereinshafen\Finance\Receipt\ReceiptType;
use Vereinshafen\Finance\Year\YearLock;

/** Every method checks finance.book and may refuse; a refused call changes nothing. */
#[Autoconfigure(public: true)]
final class BookingService
{
    private const string RECEIPT_OWNER = 'finance';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingRepository $bookings,
        private readonly FinanceAccess $access,
        private readonly YearLock $yearLock,
        private readonly BookingLog $log,
        private readonly FileStorage $storage,
        private readonly InputRules $rules,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * The rules of BookingType and AreaTransferType, which both take theirs from here.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return [
            'counterparty' => [new Assert\Length(max: 190)],
            'purpose' => [new Assert\NotBlank()],
        ];
    }

    /** @throws BookingRefusedException */
    public function create(BookingInput $input): Booking
    {
        return $this->entityManager->wrapInTransaction(function () use ($input): Booking {
            $this->yearLock->shared();
            $this->yearLock->assertOpen($input->bookedOn);
            $account = $this->account($input->accountId);
            $this->access->assertMayBook([(int) $account->getArea()->getId()]);
            $this->checkText($input);
            $this->checkInput($account, $input);
            $category = $this->usableCategory($input->categoryId, []);
            $booking = new Booking(BookingKind::Regular, $account, $input->bookedOn, $input->amountCents, $input->counterparty, $input->purpose);
            $this->entityManager->persist($booking);
            $part = new BookingPart($booking, $account->getArea(), $category, $input->amountCents);
            $this->entityManager->persist($part);
            $booking->replaceParts([$part]);
            $this->log->record($booking, LogAction::Created, null);

            return $booking;
        });
    }

    /** @throws BookingRefusedException */
    public function update(int $bookingId, BookingInput $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($bookingId, $input): void {
            $this->yearLock->shared();
            $booking = $this->locked($bookingId);
            $this->yearLock->assertOpen($booking->getBookedOn(), $input->bookedOn);
            $account = $this->account($input->accountId);
            $this->access->assertMayBook([...$this->areaIdsOf($booking), (int) $account->getArea()->getId()]);
            if ($booking->getKind() === BookingKind::AreaTransfer) {
                throw new BookingRefusedException(BookingRefusal::AreaTransferFixed);
            }
            $this->checkText($input);
            $category = $this->usableCategory($input->categoryId, $this->categoryIdsOf($booking));
            $this->checkInput($account, $input);
            $before = $this->log->snapshot($booking);
            $oldAccount = $booking->getAccount();
            $parts = $booking->getParts();
            $changesAccount = $oldAccount?->getId() !== $account->getId();
            $changesAmount = $booking->getAmountCents() !== $input->amountCents;
            if ($booking->getPartner() !== null && ($changesAccount || $changesAmount)) {
                throw new BookingRefusedException(BookingRefusal::PairedFixed);
            }
            if (count($parts) > 1 && $changesAmount) {
                throw new BookingRefusedException(BookingRefusal::AmountWhileSplit);
            }

            if (count($parts) === 1) {
                $area = $parts[0]->getArea();
                if ($oldAccount !== null && $area->getId() === $oldAccount->getArea()->getId()) {
                    $area = $account->getArea();
                }
                $isTransfer = $booking->getKind() === BookingKind::Transfer;
                $part = new BookingPart($booking, $area, $isTransfer ? null : $category, $input->amountCents);
                $this->entityManager->persist($part);
                $booking->replaceParts([$part]);
            }
            $booking->update($account, $input->bookedOn, $input->amountCents, $input->counterparty, $input->purpose);
            $this->log->record($booking, LogAction::Updated, $before);
        });
    }

    /**
     * Sets category and/or area on the single part of each booking; null keeps the value. What cannot be set is
     * left out and counted by its BookingRefusal value.
     *
     * @param list<int> $bookingIds
     *
     * @throws AccessDeniedException    the target area is not bookable
     * @throws InvalidArgumentException unknown category or area
     */
    public function changeMany(array $bookingIds, ?int $categoryId, ?int $areaId): BulkResult
    {
        if ($categoryId === null && $areaId === null) {
            throw new InvalidArgumentException('Neither category nor area given');
        }

        return $this->entityManager->wrapInTransaction(function () use ($bookingIds, $categoryId, $areaId): BulkResult {
            $this->yearLock->shared();
            $rows = $this->bookings->lock($bookingIds);
            $closed = $this->yearLock->closedAmong(...array_map(static fn(Booking $row): DateTimeImmutable => $row->getBookedOn(), $rows));
            if ($areaId !== null) {
                $this->access->assertMayBook([$areaId]);
            }
            $category = $categoryId === null ? null : ($this->category($categoryId) ?? throw new InvalidArgumentException('Unknown category ' . $categoryId));
            $area = $areaId === null ? null : ($this->entityManager->find(Area::class, $areaId) ?? throw new InvalidArgumentException('Unknown area ' . $areaId));
            if ($category?->isArchived()) {
                throw new BookingRefusedException(BookingRefusal::CategoryArchived);
            }
            if ($area?->isArchived()) {
                throw new BookingRefusedException(BookingRefusal::AreaArchived);
            }

            $changed = 0;
            $leftOut = [];
            foreach ($rows as $booking) {
                $reason = match (true) {
                    $booking->getKind() !== BookingKind::Regular => BookingRefusal::NotRegular,
                    count($booking->getParts()) !== 1 => BookingRefusal::Split,
                    in_array((int) $booking->getBookedOn()->format('Y'), $closed, true) => BookingRefusal::YearClosed,
                    !$this->access->mayBook($booking) => BookingRefusal::NotBookable,
                    default => null,
                };
                if ($reason !== null) {
                    $leftOut[$reason->value] = ($leftOut[$reason->value] ?? 0) + 1;

                    continue;
                }
                $before = $this->log->snapshot($booking);
                $old = $booking->getParts()[0];
                $part = new BookingPart($booking, $area ?? $old->getArea(), $category ?? $old->getCategory(), $old->getAmountCents());
                $this->entityManager->persist($part);
                $booking->replaceParts([$part]);
                $this->log->record($booking, LogAction::Updated, $before);
                ++$changed;
            }

            return new BulkResult($changed, $leftOut);
        });
    }

    /**
     * Replaces all parts; the categories of a transfer's parts are ignored.
     *
     * @param list<PartInput> $parts
     *
     * @throws BookingRefusedException
     */
    public function split(int $bookingId, array $parts): void
    {
        $this->entityManager->wrapInTransaction(function () use ($bookingId, $parts): void {
            $this->yearLock->shared();
            $booking = $this->locked($bookingId);
            $this->yearLock->assertOpen($booking->getBookedOn());
            $this->access->assertMayBook([...$this->areaIdsOf($booking), ...array_map(static fn(PartInput $part): int => $part->areaId, $parts)]);
            if ($booking->getKind() === BookingKind::AreaTransfer) {
                throw new BookingRefusedException(BookingRefusal::AreaTransferFixed);
            }
            $sum = 0;
            foreach ($parts as $part) {
                if ($part->amountCents === 0) {
                    throw new BookingRefusedException(BookingRefusal::PartsDiffer);
                }
                $sum += $part->amountCents;
            }
            if ($parts === [] || $sum !== $booking->getAmountCents()) {
                throw new BookingRefusedException(BookingRefusal::PartsDiffer);
            }

            $before = $this->log->snapshot($booking);
            $isTransfer = $booking->getKind() === BookingKind::Transfer;
            $keptCategories = $this->categoryIdsOf($booking);
            $keptAreas = array_map(static fn(BookingPart $part): int => (int) $part->getArea()->getId(), $booking->getParts());
            $new = [];
            foreach ($parts as $part) {
                $area = $this->entityManager->find(Area::class, $part->areaId) ?? throw new InvalidArgumentException('Unknown area ' . $part->areaId);
                if ($area->isArchived() && !in_array($part->areaId, $keptAreas, true)) {
                    throw new BookingRefusedException(BookingRefusal::AreaArchived);
                }
                $category = $isTransfer ? null : $this->usableCategory($part->categoryId, $keptCategories);
                $new[] = new BookingPart($booking, $area, $category, $part->amountCents);
                $this->entityManager->persist($new[array_key_last($new)]);
            }
            $booking->replaceParts($new);
            $this->log->record($booking, LogAction::Split, $before);
        });
    }

    /**
     * The file is stored first and deleted again when the booking refuses it.
     *
     * @throws BookingRefusedException
     * @throws InputRefusedException   at `file`: no readable file or not a type a receipt may have
     */
    public function attachReceipt(int $bookingId, string $path): Receipt
    {
        $this->checkReceiptType($path);
        $stored = $this->storage->store(self::RECEIPT_OWNER, $path);
        try {
            return $this->entityManager->wrapInTransaction(function () use ($bookingId, $stored): Receipt {
                $this->yearLock->shared();
                $booking = $this->locked($bookingId);
                $this->yearLock->assertOpen($booking->getBookedOn());
                $this->access->assertMayBook($this->areaIdsOf($booking));
                $receipt = new Receipt($booking, $stored);
                $this->entityManager->persist($receipt);
                $this->log->recordReceipt($booking, LogAction::ReceiptAttached, $stored->getOriginalName());

                return $receipt;
            });
        } catch (Throwable $exception) {
            $this->storage->delete((int) $stored->getId());

            throw $exception;
        }
    }

    /** @throws BookingRefusedException */
    public function markNoReceipt(int $bookingId, bool $noReceipt): void
    {
        $this->entityManager->wrapInTransaction(function () use ($bookingId, $noReceipt): void {
            $this->yearLock->shared();
            $booking = $this->locked($bookingId);
            $this->yearLock->assertOpen($booking->getBookedOn());
            $this->access->assertMayBook($this->areaIdsOf($booking));
            if ($booking->getKind() !== BookingKind::Regular) {
                throw new BookingRefusedException(BookingRefusal::NotRegular);
            }
            $before = $this->log->snapshot($booking);
            $booking->setNoReceipt($noReceipt);
            $this->log->record($booking, LogAction::Updated, $before);
        });
    }

    /**
     * Deletes the file after the commit.
     *
     * @throws BookingRefusedException
     * @throws InvalidArgumentException unknown, or of another booking
     */
    public function removeReceipt(int $bookingId, int $receiptId): void
    {
        $fileId = $this->entityManager->wrapInTransaction(function () use ($bookingId, $receiptId): int {
            $this->yearLock->shared();
            $booking = $this->locked($bookingId);
            $this->yearLock->assertOpen($booking->getBookedOn());
            $this->access->assertMayBook($this->areaIdsOf($booking));
            $receipt = $this->entityManager->find(Receipt::class, $receiptId);
            if ($receipt === null || $receipt->getBooking()->getId() !== $booking->getId()) {
                throw new InvalidArgumentException('Unknown receipt ' . $receiptId);
            }
            $file = $receipt->getFile();
            $this->entityManager->remove($receipt);
            $this->log->recordReceipt($booking, LogAction::ReceiptRemoved, $file->getOriginalName());

            return (int) $file->getId();
        });
        $this->storage->delete($fileId);
    }

    /**
     * $cents above 0 leaves $fromAreaId and arrives at $toAreaId.
     *
     * @throws BookingRefusedException
     */
    public function createAreaTransfer(DateTimeImmutable $date, int $fromAreaId, int $toAreaId, int $cents, string $purpose): Booking
    {
        return $this->entityManager->wrapInTransaction(function () use ($date, $fromAreaId, $toAreaId, $cents, $purpose): Booking {
            $this->yearLock->shared();
            $this->yearLock->assertOpen($date);
            $this->access->assertMayBook([$fromAreaId, $toAreaId]);
            $this->rules->check(['purpose' => [$purpose, self::constraints()['purpose']]]);
            if ($fromAreaId === $toAreaId) {
                throw new BookingRefusedException(BookingRefusal::SameArea);
            }
            if ($cents <= 0) {
                throw new BookingRefusedException(BookingRefusal::Amount);
            }
            $from = $this->entityManager->find(Area::class, $fromAreaId) ?? throw new InvalidArgumentException('Unknown area ' . $fromAreaId);
            $to = $this->entityManager->find(Area::class, $toAreaId) ?? throw new InvalidArgumentException('Unknown area ' . $toAreaId);
            if ($from->isArchived() || $to->isArchived()) {
                throw new BookingRefusedException(BookingRefusal::AreaArchived);
            }
            $booking = new Booking(BookingKind::AreaTransfer, null, $date, 0, '', $purpose);
            $this->entityManager->persist($booking);
            $parts = [new BookingPart($booking, $from, null, -$cents), new BookingPart($booking, $to, null, $cents)];
            foreach ($parts as $part) {
                $this->entityManager->persist($part);
            }
            $booking->replaceParts($parts);
            $this->log->record($booking, LogAction::Created, null);

            return $booking;
        });
    }

    /**
     * Pairs the booking with another side; null makes it a transfer without a partner. A former partner is freed.
     *
     * @throws BookingRefusedException
     */
    public function markTransfer(int $bookingId, ?int $partnerBookingId): void
    {
        $former = $this->entityManager->find(Booking::class, $bookingId)?->getPartner()?->getId();
        $ids = array_values(array_unique(array_filter([$bookingId, $partnerBookingId, $former])));
        $this->entityManager->wrapInTransaction(function () use ($bookingId, $partnerBookingId, $ids): void {
            $rows = $this->lockForPairing($ids);
            $booking = $rows[$bookingId] ?? throw new InvalidArgumentException('Unknown booking ' . $bookingId);
            $partner = $partnerBookingId === null ? null : ($rows[$partnerBookingId] ?? throw new InvalidArgumentException('Unknown booking ' . $partnerBookingId));
            $this->access->assertMayBook(array_merge(...array_map($this->areaIdsOf(...), $rows)));
            if ($booking->getKind() === BookingKind::AreaTransfer) {
                throw new BookingRefusedException(BookingRefusal::AreaTransferFixed);
            }
            if ($partner !== null) {
                if ($partner === $booking || $partner->getKind() === BookingKind::AreaTransfer || $partner->getAccount()?->getId() === $booking->getAccount()?->getId() || $partner->getAmountCents() !== -$booking->getAmountCents()) {
                    throw new BookingRefusedException(BookingRefusal::PartnerMismatch);
                }
            }

            $before = array_map($this->log->snapshot(...), $rows);
            // Release first, flush, then pair (E81).
            foreach ($rows as $row) {
                $row->setPartner(null);
            }
            $this->entityManager->flush();
            foreach ([$booking, $partner] as $side) {
                if ($side !== null) {
                    $this->makeTransfer($side);
                }
            }
            if ($partner !== null) {
                $booking->setPartner($partner);
                $partner->setPartner($booking);
            }
            foreach ($rows as $id => $row) {
                $this->log->record($row, LogAction::TransferMarked, $before[$id]);
            }
        });
    }

    /** @throws BookingRefusedException */
    public function unmarkTransfer(int $bookingId): void
    {
        $former = $this->entityManager->find(Booking::class, $bookingId)?->getPartner()?->getId();
        $ids = array_values(array_unique(array_filter([$bookingId, $former])));
        $this->entityManager->wrapInTransaction(function () use ($bookingId, $ids): void {
            $rows = $this->lockForPairing($ids);
            $booking = $rows[$bookingId] ?? throw new InvalidArgumentException('Unknown booking ' . $bookingId);
            $this->access->assertMayBook(array_merge(...array_map($this->areaIdsOf(...), $rows)));
            if ($booking->getKind() === BookingKind::AreaTransfer) {
                throw new BookingRefusedException(BookingRefusal::AreaTransferFixed);
            }
            foreach ($rows as $id => $row) {
                $before = $this->log->snapshot($row);
                $row->setPartner(null);
                $row->setKind(BookingKind::Regular);
                $this->log->record($row, LogAction::TransferUnmarked, $before);
            }
        });
    }

    /**
     * Locks the bookings and refuses when one has been paired outside of them since they were read (E82).
     *
     * @param list<int> $ids
     *
     * @return array<int, Booking>
     */
    private function lockForPairing(array $ids): array
    {
        $this->yearLock->shared();
        $rows = $this->bookings->lock($ids);
        $this->yearLock->assertOpen(...array_map(static fn(Booking $row): DateTimeImmutable => $row->getBookedOn(), $rows));
        foreach ($rows as $row) {
            $partner = $row->getPartner();
            if ($partner !== null && !in_array($partner->getId(), $ids, true)) {
                throw new BookingRefusedException(BookingRefusal::ChangedMeanwhile);
            }
        }

        return $rows;
    }

    private function makeTransfer(Booking $booking): void
    {
        $booking->setKind(BookingKind::Transfer);
        foreach ($booking->getParts() as $part) {
            $part->dropCategory();
        }
    }

    /** @throws BookingRefusedException */
    private function checkInput(Account $account, BookingInput $input): void
    {
        if ($input->amountCents === 0) {
            throw new BookingRefusedException(BookingRefusal::Amount);
        }
        if ($input->bookedOn->format('Y-m-d') < $account->getOpeningDate()->format('Y-m-d')) {
            throw new BookingRefusedException(BookingRefusal::BeforeOpening);
        }
    }

    private function locked(int $bookingId): Booking
    {
        return $this->bookings->lock([$bookingId])[$bookingId] ?? throw new InvalidArgumentException('Unknown booking ' . $bookingId);
    }

    private function account(int $id): Account
    {
        return $this->entityManager->find(Account::class, $id) ?? throw new InvalidArgumentException('Unknown account ' . $id);
    }

    /**
     * @param list<int> $keptIds the categories the booking has on its parts already
     *
     * @throws BookingRefusedException
     */
    private function usableCategory(?int $id, array $keptIds): ?Category
    {
        if ($id === null) {
            return null;
        }
        $category = $this->entityManager->find(Category::class, $id) ?? throw new BookingRefusedException(BookingRefusal::UnknownCategory);
        if ($category->isArchived() && !in_array($id, $keptIds, true)) {
            throw new BookingRefusedException(BookingRefusal::CategoryArchived);
        }

        return $category;
    }

    private function category(?int $id): ?Category
    {
        return $id === null ? null : $this->entityManager->find(Category::class, $id);
    }

    /** @return list<int> */
    private function categoryIdsOf(Booking $booking): array
    {
        $ids = [];
        foreach ($booking->getParts() as $part) {
            if ($part->getCategory() !== null) {
                $ids[] = (int) $part->getCategory()->getId();
            }
        }

        return $ids;
    }

    /** @throws InputRefusedException */
    private function checkText(BookingInput $input): void
    {
        $rules = self::constraints();
        $this->rules->check([
            'counterparty' => [$input->counterparty, $rules['counterparty']],
            'purpose' => [$input->purpose, $rules['purpose']],
        ]);
    }

    /** @throws InputRefusedException */
    private function checkReceiptType(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InputRefusedException(['file' => [new RefusedMessage('receipt.wrong_type', [], 'finance')]]);
        }
        $messages = [];
        foreach ($this->validator->validate(new File($path), [new Assert\File(mimeTypes: ReceiptType::MIME_TYPES)]) as $violation) {
            $messages[] = $violation->getCode() === Assert\File::INVALID_MIME_TYPE_ERROR
                ? new RefusedMessage('receipt.wrong_type', [], 'finance')
                : new RefusedMessage((string) $violation->getMessageTemplate(), $violation->getParameters());
        }
        if ($messages !== []) {
            throw new InputRefusedException(['file' => $messages]);
        }
    }

    /** @return list<int> the area of the account and of every part */
    private function areaIdsOf(Booking $booking): array
    {
        $ids = [];
        if ($booking->getAccount() !== null) {
            $ids[] = (int) $booking->getAccount()->getArea()->getId();
        }
        foreach ($booking->getParts() as $part) {
            $ids[] = (int) $part->getArea()->getId();
        }

        return $ids;
    }
}
