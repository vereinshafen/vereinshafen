<?php

namespace Vereinshafen\Members\Rank;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

final class RankController extends AbstractController
{
    public function __construct(
        private readonly RankService $ranks,
        private readonly RankRepository $repository,
        private readonly TranslatorInterface $translator,
        private readonly InputRules $rules,
    ) {
    }

    #[Route('/ranks', name: 'members_rank_index', methods: ['GET'])]
    #[IsGranted(MembersModule::WRITE)]
    public function index(): Response
    {
        return $this->render('@Members/rank/index.html.twig');
    }

    #[Route('/ranks/new', name: 'members_rank_new', methods: ['GET', 'POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function new(Request $request): Response
    {
        $form = $this->createForm(RankType::class, ['fee_kind' => FeeKind::Normal, 'fee_interval' => FeeInterval::Yearly, 'fee' => 0]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, FeeKind $kind, FeeInterval $interval, int $cents) => $this->ranks->create($name, $kind, $interval, $cents))) {
            return $this->saved();
        }

        return $this->renderForm($form, null);
    }

    #[Route('/ranks/{id}', name: 'members_rank_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function edit(int $id, Request $request): Response
    {
        $rank = $this->find($id);
        $form = $this->createForm(RankType::class, [
            'name' => $rank->getName(),
            'fee_kind' => $rank->getFeeKind(),
            'fee_interval' => $rank->getFeeInterval(),
            'fee' => $rank->getFeeCents(),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(string $name, FeeKind $kind, FeeInterval $interval, int $cents) => $this->ranks->update($rank, $name, $kind, $interval, $cents))) {
            return $this->saved();
        }

        return $this->renderForm($form, $rank);
    }

    #[Route('/ranks/{id}/delete', name: 'members_rank_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(MembersModule::WRITE)]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('rank-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $rank = $this->find($id);
        try {
            $this->ranks->delete($rank);
        } catch (InUseException $e) {
            $this->addFlash('danger', $this->translator->trans('rank.in_use', ['%count%' => $e->members], 'members'));

            return $this->redirectToRoute('members_rank_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
        $this->addFlash('success', $this->translator->trans('rank.deleted', [], 'members'));

        return $this->redirectToRoute('members_rank_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Rank
    {
        return $this->repository->find($id) ?? throw $this->createNotFoundException();
    }

    /**
     * Runs the change with the submitted values; a refused name stands at the field.
     *
     * @param FormInterface<mixed>                               $form
     * @param callable(string, FeeKind, FeeInterval, int): mixed $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        /** @var array{name: string, fee_kind: FeeKind, fee_interval: FeeInterval, fee: int} $data */
        $data = $form->getData();
        try {
            $change($data['name'], $data['fee_kind'], $data['fee_interval'], $data['fee']);
        } catch (InputRefusedException $e) {
            $this->rules->onto($form, $e);

            return false;
        } catch (InvalidNameException $e) {
            $form->get('name')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('rank.saved', [], 'members'));

        return $this->redirectToRoute('members_rank_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Rank $rank): Response
    {
        return $this->render('@Members/rank/form.html.twig', ['form' => $form, 'rank' => $rank], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
