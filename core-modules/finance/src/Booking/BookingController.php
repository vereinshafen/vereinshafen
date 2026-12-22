<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountRepository;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryRepository;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Intake\IntakeRepository;
use Vereinshafen\Finance\Year\YearClosing;

final class BookingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingService $bookings,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly CategoryRepository $categories,
        private readonly TranslatorInterface $translator,
        private readonly BookingPage $page,
        private readonly YearClosing $years,
        private readonly IntakeRepository $intakes,
    ) {
    }

    #[Route('', name: 'finance_index', methods: ['GET'])]
    #[IsGranted(FinanceModule::READ)]
    public function index(): Response
    {
        $ids = array_map(
            static fn(Account $account): int => (int) $account->getId(),
            $this->accounts->inAreas($this->access->readable()),
        );
        $intake = $this->intakes->latest($ids);

        return $this->render('@Finance/booking/index.html.twig', [
            'intake' => $intake,
            'count' => $intake === null ? 0 : $this->intakes->newBookings((int) $intake->getId()),
            'day' => $intake?->getCreatedAt()->setTimezone(new DateTimeZone('Europe/Berlin')),
        ]);
    }

    #[Route('/bookings/new', name: 'finance_booking_new', methods: ['GET', 'POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function new(Request $request): Response
    {
        $form = $this->createForm(BookingType::class, ['direction' => 'expense', 'booked_on' => new DateTimeImmutable(BalanceService::today()->format('Y-m-d'))], $this->options(null));
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $booking = $this->save($form, fn(BookingInput $input): Booking => $this->bookings->create($input));
            if ($booking !== null) {
                return $this->saved($booking);
            }
        }

        return $this->renderForm($form, null);
    }

    #[Route('/bookings/{id}', name: 'finance_booking_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(FinanceModule::READ)]
    public function show(int $id): Response
    {
        return $this->render('@Finance/booking/show.html.twig', $this->page->parameters($this->find($id)));
    }

    #[Route('/bookings/{id}/edit', name: 'finance_booking_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function edit(int $id, Request $request): Response
    {
        $booking = $this->find($id);
        if ($booking->getKind() === BookingKind::AreaTransfer) {
            throw $this->createNotFoundException();
        }
        if (!$this->access->mayBook($booking)) {
            throw $this->createAccessDeniedException();
        }
        if ($this->years->isClosed($booking->getBookedOn())) {
            $this->addFlash('danger', $this->translator->trans('booking.refused.year_closed', [], 'finance'));

            return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
        $form = $this->createForm(BookingType::class, [
            'account' => $booking->getAccount(),
            'direction' => $booking->getAmountCents() < 0 ? 'expense' : 'income',
            'amount' => abs($booking->getAmountCents()),
            'booked_on' => $booking->getBookedOn(),
            'counterparty' => $booking->getCounterparty(),
            'purpose' => $booking->getPurpose(),
            'category' => $booking->getParts()[0]->getCategory(),
        ], $this->options($booking));
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $this->save($form, function (BookingInput $input) use ($booking): Booking {
                $this->bookings->update((int) $booking->getId(), $input);

                return $booking;
            }, $booking);
            if ($saved !== null) {
                return $this->saved($booking);
            }
        }

        return $this->renderForm($form, $booking);
    }

    /** A booking outside the readable areas answers 404. */
    private function find(int $id): Booking
    {
        $booking = $this->entityManager->find(Booking::class, $id);
        if ($booking === null || !$this->access->mayRead($booking)) {
            throw $this->createNotFoundException();
        }

        return $booking;
    }

    /** @return array<string, mixed> */
    private function options(?Booking $booking): array
    {
        $has = [];
        $also = [];
        foreach ($booking?->getParts() ?? [] as $part) {
            if ($part->getCategory() !== null) {
                $has[] = $part->getCategory();
            }
            $also[] = $part->getArea();
        }
        if ($booking?->getAccount() !== null) {
            $also[] = $booking->getAccount()->getArea();
        }
        $areas = $this->access->bookableAreas($also);

        return [
            'accounts' => $this->accounts->inAreas(AreaSelection::only(array_map(static fn(Area $area): int => (int) $area->getId(), $areas))),
            'categories' => $this->categories->active($has),
            'with_category' => $booking === null || ($booking->getKind() === BookingKind::Regular && count($booking->getParts()) === 1),
        ];
    }

    /**
     * Runs the change; a refusal stands at the field it concerns.
     *
     * @param FormInterface<mixed>            $form
     * @param callable(BookingInput): Booking $change
     * @param Booking|null                    $booking the booking being edited
     */
    private function save(FormInterface $form, callable $change, ?Booking $booking = null): ?Booking
    {
        /** @var array{account: Account, direction: string, amount: int, booked_on: DateTimeImmutable, counterparty: string, purpose: string, category?: ?Category} $data */
        $data = $form->getData();
        $cents = $data['direction'] === 'expense' ? -$data['amount'] : $data['amount'];
        $input = new BookingInput((int) $data['account']->getId(), $data['booked_on'], $cents, $data['counterparty'], $data['purpose'], ($data['category'] ?? null)?->getId());
        try {
            return $change($input);
        } catch (BookingRefusedException $e) {
            $field = match ($e->reason) {
                BookingRefusal::BeforeOpening, BookingRefusal::YearClosed => 'booked_on',
                BookingRefusal::PairedFixed => $data['account']->getId() !== $booking?->getAccount()?->getId() ? 'account' : 'amount',
                default => 'amount',
            };
            $form->get($field)->addError(new FormError($this->translator->trans($e->translationKey(), [], 'finance')));

            return null;
        }
    }

    private function saved(Booking $booking): Response
    {
        $this->addFlash('success', $this->translator->trans('booking.saved', [], 'finance'));

        return $this->redirectToRoute('finance_booking_show', ['id' => $booking->getId()], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Booking $booking): Response
    {
        return $this->render('@Finance/booking/form.html.twig', ['form' => $form, 'booking' => $booking], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
