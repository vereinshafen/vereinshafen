<?php

namespace Vereinshafen\Area\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Area\Form\AreaType;

#[IsGranted('app.areas')]
final class AreaController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/settings/areas', name: 'areas', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $area = new Area('');
        $form = $this->createForm(AreaType::class, $area)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($area);
            $this->entityManager->flush();
            $this->addFlash('success', new TranslatableMessage('area.created', ['%name%' => $area->getName()]));

            return $this->redirectToRoute('areas_show', ['id' => $area->getId()]);
        }

        return $this->render('area/areas.html.twig', [
            'areas' => $this->entityManager->getRepository(Area::class)->findBy([], ['name' => 'ASC']),
            'form' => $form
        ]);
    }

    #[Route('/settings/areas/{id}', name: 'areas_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $area = $this->entityManager->find(Area::class, $id) ?? throw $this->createNotFoundException();
        $form = $this->createForm(AreaType::class, $area, ['archivable' => true])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'area.saved');

            return $this->redirectToRoute('areas_show', ['id' => $id]);
        }
        if ($form->isSubmitted()) {
            $this->entityManager->refresh($area);
        }

        return $this->render('area/area.html.twig', ['area' => $area, 'form' => $form]);
    }
}
