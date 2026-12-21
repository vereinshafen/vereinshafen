<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\MembersModule;
use Vereinshafen\Members\Rank\RankRepository;
use Vereinshafen\Members\Status\StatusRepository;

#[IsGranted(MembersModule::WRITE)]
final class MemberFormController extends AbstractController
{
    public function __construct(
        private readonly MemberService $members,
        private readonly MemberRepository $repository,
        private readonly FieldRepository $fields,
        private readonly StatusRepository $statuses,
        private readonly RankRepository $ranks,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/new', name: 'members_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->form(new MemberInput(), [], null);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $member = $this->members->create($this->input($form), $this->custom($form));
            } catch (MemberEmailTakenException) {
                return $this->refuseEmail($form, null);
            }

            return $this->saved($member);
        }

        return $this->renderForm($form, null);
    }

    #[Route('/{id}/edit', name: 'members_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $member = $this->find($id);
        $values = [];
        foreach ($this->fields->ordered() as $field) {
            $values[(int) $field->getId()] = $member->value($field)->value;
        }
        $form = $this->form(MemberInput::of($member), $values, $member->getId());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->members->update($member, $this->input($form), $this->custom($form));
            } catch (MemberEmailTakenException) {
                return $this->refuseEmail($form, $member);
            }

            return $this->saved($member);
        }

        return $this->renderForm($form, $member);
    }

    #[Route('/{id}/delete', name: 'members_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('member-delete-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->members->delete($this->find($id));
        $this->addFlash('success', $this->translator->trans('member.deleted', [], 'members'));

        return $this->redirectToRoute('members_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Member
    {
        return $this->repository->find($id) ?? throw $this->createNotFoundException();
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $values
     *
     * @return FormInterface<MemberInput>
     */
    private function form(MemberInput $input, array $values, ?int $memberId): FormInterface
    {
        return $this->createForm(MemberType::class, $input, [
            'statuses' => $this->statuses->ordered(),
            'ranks' => $this->ranks->ordered(),
            'fields' => $this->fields->ordered(),
            'values' => $values,
            'member_id' => $memberId,
        ]);
    }

    /** @param FormInterface<MemberInput> $form */
    private function input(FormInterface $form): MemberInput
    {
        return $form->getData();
    }

    /**
     * @param FormInterface<MemberInput> $form
     *
     * @return array<int, string|bool|DateTimeImmutable|null>
     */
    private function custom(FormInterface $form): array
    {
        $custom = [];
        /** @var Field $field */
        foreach ($this->fields->ordered() as $field) {
            $custom[(int) $field->getId()] = $form->get('custom')->get('f' . $field->getId())->getData();
        }

        return $custom;
    }

    private function saved(Member $member): Response
    {
        $this->addFlash('success', $this->translator->trans('member.saved', [], 'members'));
        if ($this->repository->hasNamesake($member)) {
            $this->addFlash('warning', $this->translator->trans('member.hint.same_name', ['%name%' => $member->getFirstName() . ' ' . $member->getLastName()], 'members'));
        }

        return $this->redirectToRoute('members_show', ['id' => $member->getId()], Response::HTTP_SEE_OTHER);
    }

    /** @param FormInterface<MemberInput> $form */
    private function refuseEmail(FormInterface $form, ?Member $member): Response
    {
        $form->get('email')->addError(new FormError($this->translator->trans('member.error.email_taken', [], 'members')));

        return $this->renderForm($form, $member);
    }

    /** @param FormInterface<MemberInput> $form */
    private function renderForm(FormInterface $form, ?Member $member): Response
    {
        return $this->render('@Members/member/form.html.twig', ['form' => $form, 'member' => $member], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
