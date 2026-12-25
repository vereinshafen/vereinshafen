<?php

namespace Vereinshafen\Finance\Import;

use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Vereinshafen\Finance\FinanceModule;

/** The counts, the comparison of the balances and the paged, filtered entries of an import preview. */
#[IsGranted(FinanceModule::BOOK)]
#[AsLiveComponent('Finance:ImportPreviewList', template: '@Finance/import/_preview_list.html.twig')]
final class ImportPreviewList
{
    use DefaultActionTrait;

    public const int PAGE_SIZE = 25;
    public const array FILTERS = ['all', 'new', 'known', 'unreadable'];

    #[LiveProp]
    public string $token = '';

    #[LiveProp(writable: true, onUpdated: 'resetPage')]
    public string $filter = 'all';

    #[LiveProp(writable: true)]
    public int $page = 1;

    private ?ImportPreview $preview = null;

    public function __construct(private readonly ImportService $imports)
    {
    }

    /** An upload of another account or another person is answered like a missing one. */
    #[PostHydrate]
    public function assertKnown(): void
    {
        try {
            $this->getPreview();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException();
        } catch (ImportRefusedException) {
        }
    }

    /** @throws InvalidArgumentException unknown token */
    public function getPreview(): ImportPreview
    {
        return $this->preview ??= $this->imports->preview($this->token);
    }

    /** @return array{new: int, known: int, unreadable: int} */
    public function getCounts(): array
    {
        $preview = $this->getPreview();

        return ['new' => count($preview->intake->new), 'known' => count($preview->intake->known), 'unreadable' => count($preview->intake->invalid) + count($preview->unreadable)];
    }

    /** @return array{cents: int, computed: int, difference: int}|null */
    public function getBalances(): ?array
    {
        $preview = $this->getPreview();
        if ($preview->closing === null || $preview->computedAfterCents === null) {
            return null;
        }

        return ['cents' => $preview->closing->cents, 'computed' => $preview->computedAfterCents, 'difference' => $preview->closing->cents - $preview->computedAfterCents];
    }

    /**
     * @return list<array{status: string, on: ?DateTimeImmutable, party: string, purpose: string, cents: ?int, reason: ?string, parameters: array<string, mixed>, domain: string, where: string}>
     */
    public function getEntries(): array
    {
        $preview = $this->getPreview();
        $rows = [];
        $add = static function (string $status, iterable $bookings) use (&$rows): void {
            foreach ($bookings as $booking) {
                $rows[] = ['status' => $status, 'on' => $booking->bookedOn, 'party' => $booking->counterparty, 'purpose' => $booking->purpose, 'cents' => $booking->amountCents, 'reason' => null, 'parameters' => [], 'domain' => 'finance', 'where' => ''];
            }
        };
        $add('new', $preview->intake->new);
        $add('known', $preview->intake->known);
        foreach ($preview->intake->invalid as $invalid) {
            $rows[] = ['status' => 'unreadable', 'on' => $invalid->booking->bookedOn, 'party' => $invalid->booking->counterparty, 'purpose' => $invalid->booking->purpose, 'cents' => $invalid->booking->amountCents, 'reason' => 'intake.invalid.' . $invalid->reason->value, 'parameters' => [], 'domain' => 'finance', 'where' => ''];
        }
        usort($rows, static fn(array $a, array $b): int => $b['on'] <=> $a['on']);
        foreach ($preview->unreadable as $entry) {
            $rows[] = ['status' => 'unreadable', 'on' => null, 'party' => '', 'purpose' => '', 'cents' => null, 'reason' => $entry->reason, 'parameters' => $entry->parameters, 'domain' => $entry->domain, 'where' => trim($entry->file . ($entry->position > 0 ? ' #' . $entry->position : ''))];
        }

        return !in_array($this->filter, ['new', 'known', 'unreadable'], true) ? $rows : array_values(array_filter($rows, fn(array $row): bool => $row['status'] === $this->filter));
    }

    public function getPages(): int
    {
        return max(1, (int) ceil(count($this->getEntries()) / self::PAGE_SIZE));
    }

    /** @return list<array{status: string, on: ?DateTimeImmutable, party: string, purpose: string, cents: ?int, reason: ?string, parameters: array<string, mixed>, domain: string, where: string}> */
    public function getPageEntries(): array
    {
        $page = min(max(1, $this->page), $this->getPages());

        return array_slice($this->getEntries(), ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
    }

    public function getCurrentPage(): int
    {
        return min(max(1, $this->page), $this->getPages());
    }

    public function resetPage(): void
    {
        $this->page = 1;
    }

    #[LiveAction]
    public function goTo(#[LiveArg] int $page): void
    {
        $this->page = max(1, $page);
    }
}
