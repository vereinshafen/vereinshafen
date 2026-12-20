<?php

namespace Vereinshafen\Finance\Category;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Finance\FinanceModule;

#[IsGranted(FinanceModule::CONFIGURE)]
final class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryService $categories,
        private readonly CategoryRepository $repository,
        private readonly TaxSpheres $spheres,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/categories', name: 'finance_category_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('@Finance/category/index.html.twig');
    }

    #[Route('/categories/new', name: 'finance_category_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(CategoryType::class, ['name' => '', 'kind' => CategoryKind::Expense, 'position' => $this->repository->nextPosition(CategoryKind::Expense), 'no_receipts' => false], ['with_kind' => true, 'with_sphere' => $this->spheres->enabled()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, kind: CategoryKind, position: int, no_receipts: bool, sphere?: TaxSphere} $data */
            $data = $form->getData();
            if ($this->save($form, fn() => $this->categories->create($data['name'], $data['kind'], $data['position'], $data['sphere'] ?? null, $data['no_receipts']))) {
                return $this->saved();
            }
        }

        return $this->renderForm($form, null);
    }

    #[Route('/categories/{id}', name: 'finance_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $category = $this->find($id);
        $form = $this->createForm(CategoryType::class, ['name' => $category->getName(), 'position' => $category->getPosition(), 'no_receipts' => $category->isNoReceipts(), 'sphere' => $category->getSphere()], ['with_sphere' => $this->spheres->enabled()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, position: int, no_receipts: bool, sphere?: TaxSphere} $data */
            $data = $form->getData();
            if ($this->save($form, fn() => $this->categories->update($category, $data['name'], $data['position'], $data['sphere'] ?? $category->getSphere(), $data['no_receipts']))) {
                return $this->saved();
            }
        }

        return $this->renderForm($form, $category);
    }

    #[Route('/categories/{id}/archive', name: 'finance_category_archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function archive(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('category-archive-' . $id, $request);
        $this->categories->archive($this->find($id));
        $this->addFlash('success', $this->translator->trans('category.archived', [], 'finance'));

        return $this->redirectToRoute('finance_category_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/categories/{id}/restore', name: 'finance_category_restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(int $id, Request $request): Response
    {
        $this->denyUnlessCsrf('category-restore-' . $id, $request);
        $this->categories->restore($this->find($id));
        $this->addFlash('success', $this->translator->trans('category.restored', [], 'finance'));

        return $this->redirectToRoute('finance_category_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Category
    {
        return $this->repository->find($id) ?? throw $this->createNotFoundException();
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * Runs the change; a refused name stands at the field.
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
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('category.saved', [], 'finance'));

        return $this->redirectToRoute('finance_category_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Category $category): Response
    {
        return $this->render('@Finance/category/form.html.twig', ['form' => $form, 'category' => $category], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
