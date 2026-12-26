<?php

namespace Vereinshafen\Finance\Receipt;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\File\FileDownload;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\File\UploadFolder;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingHints;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPage;
use Vereinshafen\Finance\Booking\BookingRefusedException;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Year\YearClosing;

final class ReceiptController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingService $bookings,
        private readonly FinanceAccess $access,
        private readonly YearClosing $years,
        private readonly FileDownload $downloads,
        private readonly TranslatorInterface $translator,
        private readonly BookingPage $page,
        private readonly UploadFolder $uploads,
    ) {
    }

    /** The card "Belege", rendered inside the page of a booking the caller has checked to be readable; $form is the one submitted and refused. */
    public function card(int $id, ?FormView $form = null): Response
    {
        $booking = $this->find($id);
        $may = $this->access->mayBook($booking) && !$this->years->isClosed($booking->getBookedOn());

        return $this->render('@Finance/receipt/_card.html.twig', [
            'booking' => $booking,
            'receipts' => $this->entityManager->getRepository(Receipt::class)->findBy(['booking' => $booking], ['id' => 'ASC']),
            'may_change' => $may,
            'regular' => $booking->getKind() === BookingKind::Regular,
            'exemption' => BookingHints::exemption($booking),
            'form' => $may ? ($form ?? $this->createForm(ReceiptType::class, null, ['action' => $this->generateUrl('finance_receipt_add', ['id' => $id])])->createView()) : null,
        ]);
    }

    #[Route('/bookings/{id}/receipts', name: 'finance_receipt_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function add(int $id, Request $request): Response
    {
        $booking = $this->find($id);
        if (!$this->access->mayBook($booking)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(ReceiptType::class, null, ['action' => $this->generateUrl('finance_receipt_add', ['id' => $id])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{file: UploadedFile} $data */
            $data = $form->getData();
            $path = $this->uploads->place($data['file']);
            try {
                $this->bookings->attachReceipt($id, $path);
                $this->addFlash('success', $this->translator->trans('receipt.added', [], 'finance'));

                return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
            } catch (BookingRefusedException $e) {
                $this->refuse($form, $this->translator->trans($e->translationKey(), [], 'finance'));
            } finally {
                $this->uploads->remove($path);
            }
        }

        return $this->render('@Finance/booking/show.html.twig', $this->page->parameters($booking) + ['receipt_form' => $form->createView()], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/bookings/{id}/no-receipt', name: 'finance_booking_no_receipt', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function markNoReceipt(int $id, Request $request): Response
    {
        $booking = $this->find($id);
        if (!$this->access->mayBook($booking) || !$this->isCsrfTokenValid('no-receipt-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->bookings->markNoReceipt($id, $request->request->getBoolean('no_receipt'));
            $this->addFlash('success', $this->translator->trans('receipt.mark_saved', [], 'finance'));
        } catch (BookingRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->translationKey(), [], 'finance'));
        }

        return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/bookings/{id}/receipts/{receipt}', name: 'finance_receipt_download', requirements: ['id' => '\d+', 'receipt' => '\d+'], methods: ['GET'])]
    #[IsGranted(FinanceModule::READ)]
    public function download(int $id, int $receipt): Response
    {
        $found = $this->entityManager->find(Receipt::class, $receipt);
        if ($found === null || $found->getBooking()->getId() !== $this->find($id)->getId()) {
            throw $this->createNotFoundException();
        }
        try {
            return $this->downloads->response((int) $found->getFile()->getId(), 'finance');
        } catch (FileUnavailableException) {
            throw $this->createNotFoundException();
        }
    }

    #[Route('/bookings/{id}/receipts/{receipt}/remove', name: 'finance_receipt_remove', requirements: ['id' => '\d+', 'receipt' => '\d+'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function remove(int $id, int $receipt, Request $request): Response
    {
        $booking = $this->find($id);
        if (!$this->access->mayBook($booking) || !$this->isCsrfTokenValid('receipt-remove-' . $receipt, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->bookings->removeReceipt($id, $receipt);
            $this->addFlash('success', $this->translator->trans('receipt.removed', [], 'finance'));
        } catch (BookingRefusedException $e) {
            $this->addFlash('danger', $this->translator->trans($e->translationKey(), [], 'finance'));
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('finance_booking_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Booking
    {
        $booking = $this->entityManager->find(Booking::class, $id);
        if ($booking === null || !$this->access->mayRead($booking)) {
            throw $this->createNotFoundException();
        }

        return $booking;
    }

    /** @param FormInterface<mixed> $form */
    private function refuse(FormInterface $form, string $message): void
    {
        $form->get('file')->addError(new FormError($message));
    }
}
