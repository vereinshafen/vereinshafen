<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\Member\MemberRepository;

final class SelfServiceController extends AbstractController
{
    public function __construct(
        private readonly SelfServiceAccess $access,
        private readonly MemberRepository $repository,
        private readonly FieldRepository $fields,
        private readonly SelfService $service,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/me', name: 'members_me', methods: ['GET', 'POST'])]
    public function me(Request $request): Response
    {
        $id = $this->access->memberId() ?? throw $this->createNotFoundException();
        $member = $this->repository->find($id) ?? throw $this->createNotFoundException();

        /** @var list<Field> $fields */
        $fields = array_values(array_filter($this->fields->ordered(), static fn(Field $field): bool => $field->isMemberEditable()));
        $values = [];
        foreach ($fields as $field) {
            $values[(int) $field->getId()] = $member->value($field)->value;
        }
        $form = $this->createForm(SelfType::class, SelfInput::of($member), ['fields' => $fields, 'values' => $values]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->service->save($member, $form->getData(), $this->custom($form, $fields));
            $this->addFlash('success', $this->translator->trans('self_service.saved', [], 'members'));

            return $this->redirectToRoute('members_me', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('@Members/self_service/me.html.twig', ['form' => $form, 'member' => $member], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param FormInterface<SelfInput> $form
     * @param list<Field>              $fields
     *
     * @return array<int, string|bool|DateTimeImmutable|null>
     */
    private function custom(FormInterface $form, array $fields): array
    {
        $custom = [];
        foreach ($fields as $field) {
            $custom[(int) $field->getId()] = $form->get('custom')->get('f' . $field->getId())->getData();
        }

        return $custom;
    }
}
