<?php

namespace Vereinshafen\Finance\Import;

use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Account\AccountRepository;
use Vereinshafen\Finance\Booking\BookingRefusedException;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

final class ImportController extends AbstractController
{
    public function __construct(
        private readonly ImportService $imports,
        private readonly AccountRepository $accounts,
        private readonly FinanceAccess $access,
        private readonly AccountKinds $kinds,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/import', name: 'finance_import', methods: ['GET', 'POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function upload(Request $request): Response
    {
        $choices = [];
        foreach ($this->accounts->inAreas($this->access->readable()) as $account) {
            $bookable = array_filter($this->access->bookableAreas(), static fn($area): bool => $area->getId() === $account->getArea()->getId());
            if ($bookable !== [] && $this->kinds->find($account->getKind()->value)?->importsFiles()) {
                $choices[$account->getName()] = (int) $account->getId();
            }
        }
        $preselected = $request->query->getInt('account');
        $form = $this->createForm(ImportType::class, ['account' => in_array($preselected, $choices, true) ? $preselected : null], ['accounts' => $choices]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{account: int, file: UploadedFile} $data */
            $data = $form->getData();
            try {
                $token = $this->imports->upload((int) $data['account'], $data['file']->getPathname(), $data['file']->getClientOriginalName());

                return $this->redirectToRoute('finance_import_preview', ['token' => $token], Response::HTTP_SEE_OTHER);
            } catch (ImportRefusedException $e) {
                $message = $this->translator->trans('import.refused.' . $e->refusal->value, [], 'finance');
            } catch (BookingRefusedException $e) {
                $message = $this->translator->trans($e->translationKey(), [], 'finance');
            }
            $form->get('file')->addError(new FormError($message));
        }

        return $this->render('@Finance/import/upload.html.twig', ['form' => $form->createView()], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/import/{token}', name: 'finance_import_preview', requirements: ['token' => '[0-9a-f]{32}'], methods: ['GET'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function preview(string $token): Response
    {
        try {
            $preview = $this->imports->preview($token);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        } catch (ImportRefusedException $e) {
            return $this->refused($token, $e);
        }

        return $this->render('@Finance/import/preview.html.twig', ['preview' => $preview, 'token' => $token]);
    }

    #[Route('/import/{token}', name: 'finance_import_commit', requirements: ['token' => '[0-9a-f]{32}'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function commit(string $token, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('import-' . $token, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $preview = $this->imports->preview($token);
            $this->imports->commit($token);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        } catch (ImportRefusedException|BookingRefusedException $e) {
            return $this->refused($token, $e);
        }
        $this->addFlash('success', $this->translator->trans('import.done', ['%count%' => count($preview->intake->new)], 'finance'));

        return $this->redirectToRoute('finance_index', ['filters' => ['account' => $preview->accountId]], Response::HTTP_SEE_OTHER);
    }

    #[Route('/import/{token}/discard', name: 'finance_import_discard', requirements: ['token' => '[0-9a-f]{32}'], methods: ['POST'])]
    #[IsGranted(FinanceModule::BOOK)]
    public function discard(string $token, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('import-' . $token, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $accountId = $this->imports->preview($token)->accountId;
            $this->imports->discard($token);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        } catch (ImportRefusedException|BookingRefusedException $e) {
            return $this->refused($token, $e);
        }

        return $this->redirectToRoute('finance_index', ['filters' => ['account' => $accountId]], Response::HTTP_SEE_OTHER);
    }

    /** The pending upload can no longer be imported: drop it, show why and return to the upload page. */
    private function refused(string $token, ImportRefusedException|BookingRefusedException $e): Response
    {
        $message = $e instanceof ImportRefusedException
            ? $this->translator->trans('import.refused.' . $e->refusal->value, [], 'finance')
            : $this->translator->trans($e->translationKey(), [], 'finance');
        try {
            $this->imports->discard($token);
        } catch (InvalidArgumentException) {
        }
        $this->addFlash('danger', $message);

        return $this->redirectToRoute('finance_import', [], Response::HTTP_SEE_OTHER);
    }
}
