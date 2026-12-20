<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

final class SplitController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingService $bookings,
        private readonly FinanceAccess $access,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/bookings/{id}/split', name: 'finance_booking_split', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function split(int $id, Request $request): Response
    {
        $booking = $this->entityManager->find(Booking::class, $id);
        if ($booking === null || !$this->access->mayRead($booking) || $booking->getKind() === BookingKind::AreaTransfer) {
            throw $this->createNotFoundException();
        }
        if (!$this->access->mayBook($booking)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(SplitType::class, SplitType::dataOf($booking), ['booking' => $booking]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{parts: array<array{area: int, category?: ?int, amount: int}>} $data */
            $data = $form->getData();
            $sign = $booking->getAmountCents() < 0 ? -1 : 1;
            $parts = array_map(static fn(array $part): PartInput => new PartInput($part['area'], $part['category'] ?? null, $part['amount'] * $sign), array_values($data['parts']));
            try {
                $this->bookings->split($id, $parts);
                $this->addFlash('success', $this->translator->trans('split.saved', [], 'finance'));

                return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
            } catch (BookingRefusedException $e) {
                $form->get('parts')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'finance')));
            }
        }

        return $this->render('@Finance/booking/show.html.twig', [
            'booking' => $booking,
            'amount' => $booking->getAmountCents(),
            'may_edit' => true,
            'split_form' => $form,
        ], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
