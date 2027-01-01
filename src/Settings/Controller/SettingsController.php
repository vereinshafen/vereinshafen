<?php

namespace Vereinshafen\Settings\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Settings\Api\SettingsCardInterface;

#[IsGranted('app.settings')]
final class SettingsController extends AbstractController
{
    /**
     * @param iterable<SettingsCardInterface> $cards
     */
    public function __construct(
        #[AutowireIterator(SettingsCardInterface::class)]
        private readonly iterable $cards,
        private readonly FormFactoryInterface $formFactory
    ) {
    }

    #[Route('/settings', name: 'settings', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $cards = [];
        $status = Response::HTTP_OK;
        foreach ($this->cards as $card) {
            // Only the form whose name the request carries is submitted.
            $form = $this->form($card)->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $card->save($form->getData());
                $this->addFlash('success', 'settings.saved');

                return $this->redirectToRoute('settings');
            }
            if ($form->isSubmitted()) {
                $this->addFlash('danger', 'settings.refused');
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
            $cards[] = ['name' => $card->name(), 'title' => $card->title(), 'form' => $form->createView()];
        }

        return $this->render('settings/index.html.twig', ['cards' => $cards], new Response(status: $status));
    }

    /**
     * @return FormInterface<mixed>
     */
    private function form(SettingsCardInterface $card): FormInterface
    {
        return $this->formFactory
            ->createNamedBuilder($card->name(), $card->formType(), $card->load())
            ->add('submit', SubmitType::class, [
                'label' => 'settings.submit',
                'translation_domain' => 'messages',
                'attr' => ['class' => 'btn btn-primary']
            ])
            ->getForm();
    }
}
