<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

#[IsGranted(FinanceModule::BOOK)]
final class AreaTransferController extends AbstractController
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly FinanceAccess $access,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/area-transfers/new', name: 'finance_area_transfer_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $areas = [];
        foreach ($this->access->bookableAreas() as $area) {
            $areas[$area->getName()] = (int) $area->getId();
        }
        $form = $this->createForm(AreaTransferType::class, ['booked_on' => new DateTimeImmutable(BalanceService::today()->format('Y-m-d'))], ['areas' => $areas]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{booked_on: DateTimeImmutable, from: int, to: int, amount: int, purpose: string} $data */
            $data = $form->getData();
            try {
                $booking = $this->bookings->createAreaTransfer($data['booked_on'], $data['from'], $data['to'], $data['amount'], $data['purpose']);
                $this->addFlash('success', $this->translator->trans('area_transfer.saved', [], 'finance'));

                return $this->redirectToRoute('finance_booking_show', ['id' => $booking->getId()], Response::HTTP_SEE_OTHER);
            } catch (BookingRefusedException $e) {
                $field = match ($e->reason) {
                    BookingRefusal::SameArea => 'to',
                    BookingRefusal::YearClosed => 'booked_on',
                    default => 'amount',
                };
                $form->get($field)->addError(new FormError($this->translator->trans($e->translationKey(), [], 'finance')));
            }
        }

        return $this->render('@Finance/booking/area_transfer.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
