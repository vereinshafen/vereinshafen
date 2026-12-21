<?php

namespace Vereinshafen\Members\Field;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

#[IsGranted(MembersModule::WRITE)]
final class FieldController extends AbstractController
{
    public function __construct(
        private readonly FieldService $fields,
        private readonly FieldRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/fields', name: 'members_field_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('@Members/field/index.html.twig');
    }

    #[Route('/fields/new', name: 'members_field_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(FieldFormType::class, ['type' => FieldType::Text, 'options' => '', 'position' => $this->repository->nextPosition(), 'in_list' => true, 'required' => false, 'member_editable' => false]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(array $data) => $this->fields->create($data['label'], $data['type'], $data['options'], $data['position'], $data['in_list'], $data['required'], $data['member_editable']))) {
            return $this->saved();
        }

        return $this->renderForm($form, null);
    }

    #[Route('/fields/{id}', name: 'members_field_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $field = $this->find($id);
        $form = $this->createForm(FieldFormType::class, [
            'label' => $field->getLabel(),
            'type' => $field->getType(),
            'options' => implode("\n", $field->getOptions()),
            'position' => $field->getPosition(),
            'in_list' => $field->isInList(),
            'required' => $field->isRequired(),
            'member_editable' => $field->isMemberEditable(),
        ], ['editing' => true]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->save($form, fn(array $data) => $this->fields->update($field, $data['label'], $data['options'], $data['position'], $data['in_list'], $data['required'], $data['member_editable']))) {
            return $this->saved();
        }

        return $this->renderForm($form, $field);
    }

    #[Route('/fields/{id}/delete', name: 'members_field_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('field-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->fields->delete($this->find($id));
        $this->addFlash('success', $this->translator->trans('field.deleted', [], 'members'));

        return $this->redirectToRoute('members_field_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Field
    {
        return $this->repository->find($id) ?? throw $this->createNotFoundException();
    }

    /**
     * Runs the change with the submitted data; a refusal stands at its field.
     *
     * @param FormInterface<mixed>                                                                                                                               $form
     * @param callable(array{label: string, type: FieldType, options: list<string>, position: int, in_list: bool, required: bool, member_editable: bool}): mixed $change
     */
    private function save(FormInterface $form, callable $change): bool
    {
        /** @var array{label: string, type: FieldType, options: string, position: int, in_list: bool, required: bool, member_editable: bool} $data */
        $data = $form->getData();
        $data['options'] = preg_split('/\R/', $data['options']) ?: [];
        try {
            $change($data);
        } catch (InvalidNameException $e) {
            $form->get('label')->addError(new FormError($this->translator->trans($e->translationKey(), [], 'core')));

            return false;
        } catch (InvalidFieldException $e) {
            $at = $e->reason === InvalidFieldException::TOO_MANY_LISTED ? 'in_list' : 'options';
            $form->get($at)->addError(new FormError($this->translator->trans($e->translationKey(), [], 'members')));

            return false;
        } catch (InUseException $e) {
            $form->get('options')->addError(new FormError($this->translator->trans('field.in_use', ['%count%' => $e->members], 'members')));

            return false;
        }

        return true;
    }

    private function saved(): Response
    {
        $this->addFlash('success', $this->translator->trans('field.saved', [], 'members'));

        return $this->redirectToRoute('members_field_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<mixed> $form */
    private function renderForm(FormInterface $form, ?Field $field): Response
    {
        return $this->render('@Members/field/form.html.twig', ['form' => $form, 'field' => $field], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
