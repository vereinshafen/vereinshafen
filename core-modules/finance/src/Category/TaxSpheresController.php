<?php

namespace Vereinshafen\Finance\Category;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Finance\FinanceModule;

#[IsGranted(FinanceModule::CONFIGURE)]
final class TaxSpheresController extends AbstractController
{
    public function __construct(
        private readonly TaxSpheres $spheres,
        private readonly CategoryRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/spheres', name: 'finance_spheres', methods: ['GET', 'POST'])]
    public function spheres(Request $request): Response
    {
        $categories = $this->repository->findBy([], ['kind' => 'DESC', 'position' => 'ASC', 'name' => 'ASC']);
        $current = [];
        foreach ($categories as $category) {
            $current[(string) $category->getId()] = $category->getSphere();
        }
        $form = $this->createForm(TaxSpheresType::class, ['enabled' => $this->spheres->enabled(), 'spheres' => $current], ['categories' => $categories]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{enabled: bool, spheres: array<string, ?TaxSphere>} $data */
            $data = $form->getData();
            $assigned = [];
            foreach ($data['spheres'] as $id => $sphere) {
                $assigned[(int) $id] = $sphere;
            }
            $missing = $this->spheres->save($data['enabled'], $assigned);
            if ($missing === []) {
                $this->addFlash('success', $this->translator->trans('sphere.saved', [], 'finance'));

                return $this->redirectToRoute('finance_spheres', [], Response::HTTP_SEE_OTHER);
            }
            foreach ($missing as $id) {
                $form->get('spheres')->get((string) $id)->addError(new FormError($this->translator->trans('sphere.missing', [], 'finance')));
            }
        }

        return $this->render('@Finance/category/spheres.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
