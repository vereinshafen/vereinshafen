<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Finance\FinanceModule;

final class BookingController extends AbstractController
{
    #[Route('', name: 'finance_index', methods: ['GET'])]
    #[IsGranted(FinanceModule::READ)]
    public function index(): Response
    {
        return $this->render('@Finance/booking/index.html.twig');
    }
}
