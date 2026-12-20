<?php

namespace Vereinshafen\Finance\Log;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Vereinshafen\Finance\Booking\Booking;

final class BookingLogController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingLogView $view,
    ) {
    }

    /** The card "Änderungsprotokoll", rendered inside the page of a booking the caller has checked to be readable. */
    public function card(int $id): Response
    {
        $booking = $this->entityManager->find(Booking::class, $id) ?? throw $this->createNotFoundException();

        return $this->render('@Finance/log/_card.html.twig', ['rows' => $this->view->rows($booking)]);
    }
}
