<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Booking\BookingRepository;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Log\BookingLog;
use Vereinshafen\Finance\Log\LogAction;
use Vereinshafen\Finance\Year\ClosedYear;
use Vereinshafen\Finance\Year\YearLock;

/** What every import path uses to store bookings. */
#[Autoconfigure(public: true)]
final class BookingIntake
{
    private const string FEE_HINT = 'fee';
    private const int EXTERNAL_ID_LENGTH = 100;
    private const string FEE_CATEGORY = 'Gebühren';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingRepository $bookings,
        private readonly FinanceAccess $access,
        private readonly YearLock $yearLock,
        private readonly BookingLog $log,
        private readonly Actor $actor,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    /** @param iterable<IncomingBooking> $incoming */
    public function preview(int $accountId, iterable $incoming): IntakePreview
    {
        return $this->classify($this->account($accountId), array_values([...$incoming]));
    }

    /**
     * Stores the new bookings of the preview, classified again inside the transaction; one that does not come out new is skipped.
     *
     * @return int the id of the intake
     *
     * @throws \Vereinshafen\Finance\Booking\BookingRefusedException a day lies in a closed year
     */
    public function commit(int $accountId, string $source, string $fileName, IntakePreview $preview, ?StatementBalance $balance, ?int $fileId = null): int
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($accountId, $source, $fileName, $preview, $balance, $fileId): int {
            $this->yearLock->shared();
            $days = array_map(static fn(IncomingBooking $booking): DateTimeImmutable => $booking->bookedOn, $preview->new);
            if ($days !== []) {
                $this->yearLock->assertOpen(...$days);
            }
            $account = $this->account($accountId);
            $this->access->assertMayBook([(int) $account->getArea()->getId()]);
            $principal = $this->actor->principal() ?? throw new LogicException('Nobody is logged in.');
            $file = $fileId === null ? null : $this->entityManager->find(StoredFile::class, $fileId);
            $intake = new Intake($account, $source, $fileName, $principal->key(), $balance?->cents, $balance?->on, $file);
            $this->entityManager->persist($intake);
            $fee = $this->feeCategory();
            foreach ($this->classify($account, $preview->new)->new as $incoming) {
                $booking = Booking::imported($account, $incoming, $intake);
                $this->entityManager->persist($booking);
                $parts = [];
                foreach ($incoming->parts ?: [new IncomingPart($incoming->amountCents)] as $part) {
                    $parts[] = new BookingPart($booking, $account->getArea(), $part->categoryHint === self::FEE_HINT ? $fee : null, $part->amountCents);
                    $this->entityManager->persist($parts[array_key_last($parts)]);
                }
                $booking->replaceParts($parts);
                $this->log->record($booking, LogAction::Imported, null);
            }
            $this->entityManager->flush();

            return (int) $intake->getId();
        });
        $this->events->dispatch(new BookingsImported($result));

        return $result;
    }

    /** @param list<IncomingBooking> $incoming */
    private function classify(Account $account, array $incoming): IntakePreview
    {
        $stored = array_flip($this->bookings->externalIdsOf((int) $account->getId(), array_values(array_unique(array_map(static fn(IncomingBooking $booking): string => $booking->externalId, $incoming)))));
        $closed = array_flip(array_map(intval(...), $this->entityManager->createQuery('SELECT c.year FROM ' . ClosedYear::class . ' c')->getSingleColumnResult()));
        $opening = $account->getOpeningDate()->format('Y-m-d');
        $new = $known = $invalid = [];
        $seen = [];
        foreach ($incoming as $booking) {
            if (isset($stored[$booking->externalId]) || isset($seen[$booking->externalId])) {
                $known[] = $booking;
                continue;
            }
            $seen[$booking->externalId] = true;
            $reason = match (true) {
                mb_strlen($booking->externalId) > self::EXTERNAL_ID_LENGTH => IntakeReason::ExternalIdTooLong,
                $booking->amountCents === 0 => IntakeReason::ZeroAmount,
                $booking->bookedOn->format('Y-m-d') < $opening => IntakeReason::BeforeOpening,
                isset($closed[(int) $booking->bookedOn->format('Y')]) => IntakeReason::ClosedYear,
                default => null,
            };
            if ($reason === null) {
                $new[] = $booking;
            } else {
                $invalid[] = new InvalidBooking($booking, $reason);
            }
        }

        return new IntakePreview($new, $known, $invalid);
    }

    private function feeCategory(): ?Category
    {
        return $this->entityManager->getRepository(Category::class)->findOneBy(['name' => self::FEE_CATEGORY, 'kind' => CategoryKind::Expense, 'archivedAt' => null]);
    }

    private function account(int $id): Account
    {
        return $this->entityManager->find(Account::class, $id) ?? throw new InvalidArgumentException('Unknown account ' . $id);
    }
}
