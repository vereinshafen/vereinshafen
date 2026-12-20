<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Year\YearClosing;

final class TransferController extends AbstractController
{
    private const MAX_CANDIDATES = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingService $bookings,
        private readonly BookingRepository $repository,
        private readonly FinanceAccess $access,
        private readonly TranslatorInterface $translator,
        private readonly YearClosing $years,
    ) {
    }

    /** The card "Umbuchung", rendered inside the page of a booking the caller has checked to be readable. */
    public function card(int $id): Response
    {
        $booking = $this->entityManager->find(Booking::class, $id) ?? throw $this->createNotFoundException();
        $partner = $booking->getPartner();
        $partner = $partner !== null && $this->access->mayRead($partner) ? $partner : null;
        $may = $this->access->mayBook($booking) && ($booking->getPartner() === null || $this->access->mayBook($booking->getPartner()))
            && !$this->years->isClosed($booking->getBookedOn())
            && ($booking->getPartner() === null || !$this->years->isClosed($booking->getPartner()->getBookedOn()));
        $candidates = [];
        if ($may && $booking->getPartner() === null) {
            $candidates = array_slice(array_values(array_filter(
                $this->repository->transferCandidates($booking),
                fn(Booking $candidate): bool => $this->access->mayRead($candidate) && $this->access->mayBook($candidate) && !$this->years->isClosed($candidate->getBookedOn()),
            )), 0, self::MAX_CANDIDATES);
        }

        return $this->render('@Finance/booking/_transfer.html.twig', [
            'booking' => $booking,
            'partner' => $partner,
            'may_change' => $may,
            'candidates' => $candidates,
        ]);
    }

    #[Route('/bookings/{id}/transfer', name: 'finance_booking_transfer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function mark(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('booking-transfer-' . $id, $request);
        $booking = $this->find($id);
        $partnerId = (int) $request->request->get('partner') ?: null;
        if ($partnerId !== null) {
            $partner = $this->entityManager->find(Booking::class, $partnerId);
            if ($partner === null || !$this->access->mayRead($partner)) {
                throw $this->createNotFoundException();
            }
        }

        return $this->run(fn() => $this->bookings->markTransfer((int) $booking->getId(), $partnerId), 'transfer.marked', $id);
    }

    #[Route('/bookings/{id}/regular', name: 'finance_booking_regular', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function unmark(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('booking-regular-' . $id, $request);
        $booking = $this->find($id);

        return $this->run(fn() => $this->bookings->unmarkTransfer((int) $booking->getId()), 'transfer.unmarked', $id);
    }

    private function find(int $id): Booking
    {
        $booking = $this->entityManager->find(Booking::class, $id);
        if ($booking === null || !$this->access->mayRead($booking) || $booking->getKind() === BookingKind::AreaTransfer) {
            throw $this->createNotFoundException();
        }

        return $booking;
    }

    private function run(callable $change, string $done, int $id): Response
    {
        try {
            $change();
            $this->addFlash('success', $this->translator->trans($done, [], 'finance'));
        } catch (BookingRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->translationKey(), [], 'finance'));
        }

        return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
