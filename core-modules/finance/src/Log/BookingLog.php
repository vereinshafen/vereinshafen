<?php

namespace Vereinshafen\Finance\Log;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Category\Category;

/** Writes the change log inside the transaction of the writer; the caller flushes. */
#[Autoconfigure(public: true)]
final class BookingLog
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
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
                'category' => $this->categoryName($part->getCategory()),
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
            'no_receipt' => $booking->isNoReceipt(),
            'parts' => $parts,
        ];
    }

    /** The name; with its kind when a category of the other kind has the same name. */
    private function categoryName(?Category $category): ?string
    {
        if ($category === null) {
            return null;
        }
        $twin = (int) $this->entityManager->createQuery('SELECT COUNT(c.id) FROM ' . Category::class . ' c WHERE c.name = :name AND c.kind != :kind')
            ->setParameter('name', $category->getName())
            ->setParameter('kind', $category->getKind())
            ->getSingleScalarResult();

        return $twin === 0 ? $category->getName() : sprintf('%s (%s)', $category->getName(), $this->translator->trans('category.kinds.' . $category->getKind()->value, [], 'finance'));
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
            if ($booking->isNoReceipt() === false) {
                unset($now['no_receipt']);
            }
            $this->persist($booking, $action, null, $now);

            return;
        }
        $old = [];
        $new = [];
        foreach ($now as $field => $value) {
            if ($before[$field] !== $value) {
                $old[$field] = $before[$field];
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
