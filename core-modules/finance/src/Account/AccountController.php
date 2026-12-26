<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Finance\FinanceModule;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AccountRepository $repository,
        private readonly AreaRepository $areas,
        private readonly AccountKinds $kinds,
        private readonly InputRules $rules,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/accounts', name: 'finance_account_index', methods: ['GET'])]
    #[IsGranted(FinanceModule::READ)]
    public function index(): Response
    {
        return $this->render('@Finance/account/index.html.twig');
    }

    #[Route('/accounts/new', name: 'finance_account_new', methods: ['GET', 'POST'])]
    #[IsGranted(FinanceModule::CONFIGURE)]
    public function new(Request $request): Response
    {
        $form = $this->createForm(AccountType::class, ['name' => '', 'opening_balance' => 0, 'opening_date' => new DateTimeImmutable(BalanceService::today()->format('Y-m-d'))], ['areas' => $this->areas->active()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            [$name, $kind, $area, $balance, $date, $identifier] = $this->values($form);
            if ($this->save($form, fn() => $this->accounts->create($name, $kind, $area, $balance, $date, $identifier))) {
                return $this->saved();
            }
        }

        return $this->renderForm($form, null);
    }

    #[Route('/accounts/{id}', name: 'finance_account_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(FinanceModule::CONFIGURE)]
    public function edit(int $id, Request $request): Response
    {
        $account = $this->repository->find($id) ?? throw $this->createNotFoundException();
        $form = $this->createForm(AccountType::class, [
            'name' => $account->getName(),
            'kind' => $account->getKind(),
            'area' => $account->getArea(),
            'identifier' => $account->getIdentifier(),
            'opening_balance' => $account->getOpeningBalanceCents(),
            'opening_date' => $account->getOpeningDate(),
        ], ['areas' => $this->areaChoices($account->getArea()), 'stored_kind' => $this->kinds->find($account->getKind()) === null ? $account->getKind() : null]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            [$name, $kind, $area, $balance, $date, $identifier] = $this->values($form);
            if ($this->save($form, fn() => $this->accounts->update($account, $name, $kind, $area, $balance, $date, $identifier))) {
                return $this->saved();
            }
        }

        return $this->renderForm($form, $account);
    }

    /** @return list<Area> active areas plus the one the account has */
    private function areaChoices(Area $own): array
    {
        $areas = $this->areas->active();
        if (!in_array($own, $areas, true)) {
            $areas[] = $own;
        }

        return $areas;
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array{string, string, Area, int, DateTimeImmutable, ?string}
     */
    private function values(FormInterface $form): array
    {
        /** @var array{name: string, kind: string, area: Area, opening_balance: int, opening_date: DateTimeImmutable, identifier: ?string} $data */
        $data = $form->getData();

        return [$data['name'], $data['kind'], $data['area'], $data['opening_balance'], $data['opening_date'], $data['identifier']];
    }

    /**
     * Runs the change; a refused name or date stands at its field.
     *
     * @param FormInterface<mixed> $form
     * @param callable(): mixed    $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        try {
            $change();
        } catch (InvalidNameException $e) {
            $form->get('name')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        } catch (InputRefusedException $e) {
            $this->rules->onto($form, $e);

            return false;
        } catch (OpeningDateException) {
            $form->get('opening_date')->addError(new FormError($this->translator->trans('account.opening_date_taken', [], 'finance')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('account.saved', [], 'finance'));

        return $this->redirectToRoute('finance_account_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Account $account): Response
    {
        return $this->render('@Finance/account/form.html.twig', ['form' => $form, 'account' => $account], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
