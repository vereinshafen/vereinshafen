<?php

namespace Vereinshafen\Finance\Log;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Finance\Booking\Booking;

/** Writes the change log inside the transaction of the writer; the caller flushes. */
#[Autoconfigure(public: true)]
final class BookingLog
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {
    }

    /**
     * The fields as they are now.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Booking $booking): array
    {
        $parts = [];
        foreach ($booking->getParts() as $part) {
            $parts[] = [
                'area' => $part->getArea()->getName(),
                'category' => $part->getCategory()?->getName(),
                'amount_cents' => $part->getAmountCents(),
            ];
        }

        return [
            'account' => $booking->getAccount()?->getName(),
            'booked_on' => $booking->getBookedOn()->format('Y-m-d'),
            'amount_cents' => $booking->getAmountCents(),
            'counterparty' => $booking->getCounterparty(),
            'purpose' => $booking->getPurpose(),
            'kind' => $booking->getKind()->value,
            'partner_id' => $booking->getPartner()?->getId(),
            'parts' => $parts,
        ];
    }

    /**
     * Persists an entry with what differs from $before (null: created), none when nothing does.
     *
     * @param array<string, mixed>|null $before
     */
    public function record(Booking $booking, LogAction $action, ?array $before): void
    {
        $now = $this->snapshot($booking);
        if ($before === null) {
            $this->persist($booking, $action, null, $now);

            return;
        }
        $old = [];
        $new = [];
        foreach ($now as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $old[$field] = $before[$field] ?? null;
                $new[$field] = $value;
            }
        }
        if ($new !== []) {
            $this->persist($booking, $action, $old, $new);
        }
    }

    public function recordReceipt(Booking $booking, LogAction $action, string $fileName): void
    {
        $attached = $action === LogAction::ReceiptAttached;
        $this->persist($booking, $action, $attached ? null : ['receipt' => $fileName], $attached ? ['receipt' => $fileName] : null);
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function persist(Booking $booking, LogAction $action, ?array $before, ?array $after): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof PrincipalInterface) {
            throw new LogicException('Nobody is logged in.');
        }
        $this->entityManager->persist(new LogEntry($booking, $user->key(), $action, $before, $after));
    }
}
