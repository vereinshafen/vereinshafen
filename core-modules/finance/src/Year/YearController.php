<?php

namespace Vereinshafen\Finance\Year;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\PrincipalNames;
use Vereinshafen\Finance\Booking\BookingHint;
use Vereinshafen\Finance\Booking\BookingHints;
use Vereinshafen\Finance\FinanceModule;

#[IsGranted(FinanceModule::CLOSE)]
final class YearController extends AbstractController
{
    public function __construct(
        private readonly YearClosing $closing,
        private readonly BookingHints $hints,
        private readonly PrincipalNames $names,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/years', name: 'finance_year_index', methods: ['GET'])]
    public function index(): Response
    {
        $rows = array_map(fn(YearRow $row): array => [
            'year' => $row->year,
            'no_category' => $this->hints->countInYear(BookingHint::NoCategory, $row->year),
            'no_receipt' => $this->hints->countInYear(BookingHint::NoReceipt, $row->year),
            'closed_at' => $row->closedAt,
            'closed_by' => $row->closedBy === null ? null : $this->names->of($row->closedBy),
        ], $this->closing->years());

        return $this->render('@Finance/year/index.html.twig', ['rows' => $rows]);
    }

    #[Route('/years/{year}/close', name: 'finance_year_close', requirements: ['year' => '\d+'], methods: ['POST'])]
    public function close(int $year, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('year-close-' . $year, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->closing->close($year);
            $this->addFlash('success', $this->translator->trans('year.closed', ['%year%' => $year], 'finance'));
        } catch (YearRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->translationKey(), [], 'finance'));
        }

        return $this->redirectToRoute('finance_year_index', [], Response::HTTP_SEE_OTHER);
    }
}
