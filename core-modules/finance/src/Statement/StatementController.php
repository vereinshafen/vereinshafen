<?php

namespace Vereinshafen\Finance\Statement;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\File\FileResponse;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingHint;
use Vereinshafen\Finance\Booking\BookingHints;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

#[IsGranted(FinanceModule::READ)]
final class StatementController extends AbstractController
{
    private const string CUSTOM = 'custom';

    public function __construct(
        private readonly StatementCalculator $calculator,
        private readonly StatementBookings $bookings,
        private readonly StatementPdf $pdf,
        private readonly StatementTable $table,
        private readonly FinanceAccess $access,
        private readonly AreaRepository $areas,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/statement', name: 'finance_statement', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $input = $this->read($request);
        $statement = $input['query'] === null ? null : $this->calculator->compute($input['query']);

        return $this->render('@Finance/statement/index.html.twig', [
            'statement' => $statement,
            'errors' => $input['errors'],
            'year' => $input['year'],
            'from' => $input['from'],
            'to' => $input['to'],
            'years' => $this->years(),
            'areas' => $this->readableAreas(),
            'chosen' => $input['chosen'],
        ]);
    }

    #[Route('/statement/pdf', name: 'finance_statement_pdf', methods: ['GET'])]
    public function pdf(Request $request): Response
    {
        $input = $this->read($request);
        if ($input['query'] === null) {
            throw $this->createNotFoundException();
        }
        $names = $this->areaNames($input['chosen']);
        $content = $this->pdf->render($this->calculator->compute($input['query']), $names);
        $name = sprintf('Einnahmen-Überschuss-Rechnung-%s-%s.pdf', $input['query']->from->format('Y-m-d'), $input['query']->to->format('Y-m-d'));

        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, 'statement.pdf'),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/statement/table', name: 'finance_statement_table', methods: ['GET'])]
    public function table(Request $request): Response
    {
        $input = $this->read($request);
        if ($input['query'] === null) {
            throw $this->createNotFoundException();
        }
        $path = $this->table->write($this->calculator->compute($input['query']), $this->areaNames($input['chosen']));
        $name = sprintf('Einnahmen-Überschuss-Rechnung-%s-%s.xlsx', $input['query']->from->format('Y-m-d'), $input['query']->to->format('Y-m-d'));

        return FileResponse::attachment($path, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name, 'statement.xlsx', true);
    }

    #[Route('/statement/bookings', name: 'finance_statement_bookings', methods: ['GET'])]
    public function bookings(Request $request): Response
    {
        $input = $this->read($request);
        if ($input['query'] === null) {
            throw $this->createNotFoundException();
        }
        $refs = array_values(array_filter(
            array_map(static fn(mixed $ref): string => is_string($ref) ? $ref : '', $request->query->all('lines')),
            static fn(string $ref): bool => preg_match('/^(c\d+|ni|ne|t\d*)$/', $ref) === 1,
        ));
        $entries = $this->bookings->find($input['query'], $refs);
        $receipts = [];
        foreach ($entries as $entry) {
            $receipts[(int) $entry->booking->getId()] = BookingHints::applies($entry->booking, BookingHint::NoReceipt);
        }

        return $this->render('@Finance/statement/bookings.html.twig', [
            'entries' => $entries,
            'no_receipt' => $receipts,
            'query' => $input['query'],
            'back' => $this->params($input['query']),
        ]);
    }

    /**
     * @param list<int> $chosen
     *
     * @return list<string>
     */
    private function areaNames(array $chosen): array
    {
        return array_values(array_map(
            static fn(Area $area): string => $area->getName(),
            array_filter($this->readableAreas(), static fn(Area $area): bool => in_array((int) $area->getId(), $chosen, true)),
        ));
    }

    /**
     * Period and areas of the request. The query is null when an error stands at a field.
     *
     * @return array{query: StatementQuery|null, errors: array<string, string>, year: string, from: string, to: string, chosen: list<int>}
     */
    private function read(Request $request): array
    {
        $errors = [];
        $years = $this->years();
        $year = (string) $request->query->get('year', '');
        $from = (string) $request->query->get('from', '');
        $to = (string) $request->query->get('to', '');
        $fresh = $request->query->count() === 0;

        if ($fresh || ($year === '' && $from === '' && $to === '')) {
            $year = (string) ($years[0] ?? BalanceService::today()->format('Y'));
        }
        $numeric = preg_match('/^\d{4}$/', $year) === 1;
        if ($numeric) {
            $from = $year . '-01-01';
            $to = $year . '-12-31';
        } else {
            $year = self::CUSTOM;
        }
        $start = self::day($from);
        $end = self::day($to);
        if ($start === null) {
            $errors['from'] = 'statement.error.date';
        }
        if ($end === null) {
            $errors['to'] = 'statement.error.date';
        }
        if ($start !== null && $end !== null && $start > $end) {
            $errors['to'] = 'statement.error.order';
        }

        $readable = $this->readableAreas();
        $readableIds = array_map(static fn(Area $area): int => (int) $area->getId(), $readable);
        if ($fresh) {
            $chosen = $readableIds;
        } else {
            $asked = array_map(static fn(mixed $id): int => is_scalar($id) ? (int) $id : 0, $request->query->all('areas'));
            $chosen = array_values(array_unique(array_intersect($asked, $readableIds)));
            if ($chosen === []) {
                $errors['areas'] = 'statement.error.areas';
            }
        }

        $query = $start !== null && $end !== null && $errors === [] ? new StatementQuery($start, $end, AreaSelection::only($chosen)) : null;

        return ['query' => $query, 'errors' => array_map(fn(string $key): string => $this->translator->trans($key, [], 'finance'), $errors), 'year' => $year, 'from' => $start?->format('d.m.Y') ?? $from, 'to' => $end?->format('d.m.Y') ?? $to, 'chosen' => $chosen];
    }

    /** @return array<string, mixed> the parameters that name period and areas in a link */
    private function params(StatementQuery $query): array
    {
        return ['from' => $query->from->format('Y-m-d'), 'to' => $query->to->format('Y-m-d'), 'areas' => $query->areas->ids()];
    }

    private static function day(string $value): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $typed) === 1) {
            $value = checkdate((int) $typed[2], (int) $typed[1], (int) $typed[3]) ? sprintf('%04d-%02d-%02d', $typed[3], $typed[2], $typed[1]) : '';
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }

    /** @return list<Area> the readable areas by name, archived ones included */
    private function readableAreas(): array
    {
        $readable = $this->access->readable();
        $areas = array_values(array_filter($this->areas->findAll(), static fn(Area $area): bool => $readable->contains((int) $area->getId())));
        usort($areas, static fn(Area $a, Area $b): int => strcmp($a->getName(), $b->getName()));

        return $areas;
    }

    /** @return list<int> the years with readable bookings, latest first */
    private function years(): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('MIN(b.bookedOn) AS earliest', 'MAX(b.bookedOn) AS latest')->from(Booking::class, 'b');
        $this->access->restrict($query, 'b');
        $range = $query->getQuery()->getSingleResult();
        $years = [];
        if (is_array($range) && isset($range['earliest'], $range['latest'])) {
            for ($year = (int) substr((string) $range['latest'], 0, 4); $year >= (int) substr((string) $range['earliest'], 0, 4); --$year) {
                $years[] = $year;
            }
        }

        return $years;
    }
}
