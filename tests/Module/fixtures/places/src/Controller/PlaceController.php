<?php

namespace Vereinshafen\Places\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Access\UserAreas;
use Vereinshafen\Places\Entity\Place;
use Vereinshafen\Places\Form\PlaceType;

final class PlaceController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserAreas $userAreas
    ) {
    }

    #[Route('/places', name: 'places', methods: ['GET'])]
    #[IsGranted('places.view')]
    public function list(): Response
    {
        $places = $this->entityManager->createQueryBuilder()
            ->select('place')
            ->from(Place::class, 'place')
            ->where('place.area IN (:areas)')
            ->setParameter('areas', $this->userAreas->all('places.view'))
            ->orderBy('place.name')
            ->getQuery()
            ->getResult();

        return $this->render('@PlacesModule/places.html.twig', ['places' => $places]);
    }

    #[Route('/places/{id}', name: 'places_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('places.view', subject: 'place')]
    public function show(Place $place): Response
    {
        return $this->render('@PlacesModule/place.html.twig', ['place' => $place]);
    }

    #[Route('/places/new', name: 'places_new', methods: ['GET', 'POST'])]
    #[IsGranted('places.view')]
    public function new(Request $request): Response
    {
        $form = $this->createForm(PlaceType::class, null, ['areas' => $this->userAreas->active('places.view')]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist(new Place($form->get('name')->getData(), $form->get('area')->getData()));
            $this->entityManager->flush();

            return $this->redirectToRoute('places');
        }

        return $this->render('@PlacesModule/new.html.twig', ['form' => $form]);
    }
}
