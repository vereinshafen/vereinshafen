<?php

namespace Vereinshafen\Finance\Log;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Security\PrincipalNames;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\FinanceAccess;

/** The rows of the change log of a booking, as the reader may see them. */
final class BookingLogView
{
    private const DASH = '–';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PrincipalNames $names,
        private readonly FinanceAccess $access,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Newest first.
     *
     * @return list<LogRow>
     */
    public function rows(Booking $booking): array
    {
        $entries = $this->entityManager->getRepository(LogEntry::class)->findBy(['booking' => $booking], ['at' => 'DESC', 'id' => 'DESC']);
        $rows = [];
        foreach ($entries as $entry) {
            $who = $this->names->of($entry->getPrincipalKey());
            foreach ($this->fields($entry) as [$field, $before, $after]) {
                $rows[] = new LogRow($entry->getAt(), $who, $this->t('log.fields.' . $field), $before, $after);
            }
        }

        return $rows;
    }

    /** @return list<array{string, string, string}> field key, old and new text */
    private function fields(LogEntry $entry): array
    {
        $before = $entry->getBefore();
        $after = $entry->getAfter() ?? [];
        if ($entry->getAction() === LogAction::Created) {
            return [['booking', self::DASH, $this->t('log.created')]];
        }
        if ($entry->getAction() === LogAction::Imported) {
            return [['booking', self::DASH, $this->t('log.imported')]];
        }
        $fields = [];
        foreach ($after as $field => $value) {
            $old = $before[$field] ?? null;
            if ($field === 'parts') {
                array_push($fields, ...$this->partFields((array) $old, (array) $value));
                continue;
            }
            $fields[] = [$field, $this->show($field, $old), $this->show($field, $value)];
        }
        foreach ($before ?? [] as $field => $value) {
            if (!array_key_exists($field, $after)) {
                $fields[] = [$field, $this->show($field, $value), self::DASH];
            }
        }

        return $fields;
    }

    /**
     * @param array<int, array{area: string, category: ?string, amount_cents: int}> $old
     * @param array<int, array{area: string, category: ?string, amount_cents: int}> $new
     *
     * @return list<array{string, string, string}>
     */
    private function partFields(array $old, array $new): array
    {
        if (count($old) !== 1 || count($new) !== 1) {
            return [['parts', $this->parts($old), $this->parts($new)]];
        }
        $fields = [];
        foreach (['area', 'category'] as $key) {
            if ($old[0][$key] !== $new[0][$key]) {
                $fields[] = [$key, $old[0][$key] ?? self::DASH, $new[0][$key] ?? self::DASH];
            }
        }

        return $fields;
    }

    /** @param array<int, array{area: string, category: ?string, amount_cents: int}> $parts */
    private function parts(array $parts): string
    {
        $texts = array_map(
            fn(array $part): string => sprintf('%s · %s %s', $part['area'], $part['category'] ?? self::DASH, $this->euro($part['amount_cents'])),
            $parts,
        );

        return $this->translator->trans('log.parts', ['%count%' => count($parts)], 'finance') . ': ' . implode(', ', $texts);
    }

    private function show(string $field, mixed $value): string
    {
        if ($field === 'no_receipt') {
            return $this->t($value ? 'log.yes' : 'log.no');
        }
        if ($value === null || $value === '') {
            return self::DASH;
        }

        return match ($field) {
            'amount_cents' => $this->euro((int) $value),
            'booked_on' => date('d.m.Y', (int) strtotime((string) $value)),
            'kind' => $this->t('log.kinds.' . $value),
            'partner_id' => $this->partner((int) $value),
            default => (string) $value,
        };
    }

    private function partner(int $id): string
    {
        $partner = $this->entityManager->find(Booking::class, $id);
        if ($partner === null || !$this->access->mayRead($partner)) {
            return $this->t('log.partner_hidden');
        }

        return implode(' · ', [
            $partner->getAccount()?->getName() ?? self::DASH,
            $partner->getBookedOn()->format('d.m.Y'),
            $partner->getCounterparty() !== '' ? $partner->getCounterparty() : $partner->getPurpose(),
        ]);
    }

    private function euro(int $cents): string
    {
        return (new Euro($cents))->format();
    }

    private function t(string $key): string
    {
        return $this->translator->trans($key, [], 'finance');
    }
}
