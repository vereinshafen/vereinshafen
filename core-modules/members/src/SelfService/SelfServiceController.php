<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\Member\MemberEmailTakenException;
use Vereinshafen\Members\Member\MemberRepository;

final class SelfServiceController extends AbstractController
{
    public function __construct(
        private readonly SelfServiceAccess $access,
        private readonly MemberRepository $repository,
        private readonly FieldRepository $fields,
        private readonly SelfService $service,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
        private readonly InputRules $rules,
    ) {
    }

    #[Route('/me', name: 'members_me', methods: ['GET', 'POST'], options: ['login_only' => true])]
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
            try {
                $saved = $this->service->save($member, $form->getData(), $this->custom($form, $fields));
                $this->addFlash('success', $saved->pendingEmail === null
                    ? $this->translator->trans('self_service.saved', [], 'members')
                    : $this->translator->trans('self_service.saved_email', ['%email%' => $saved->pendingEmail], 'members'));

                return $this->redirectToRoute('members_me', [], Response::HTTP_SEE_OTHER);
            } catch (InputRefusedException $e) {
                $this->rules->onto($form, $e);
            } catch (MemberEmailTakenException) {
                $form->get('email')->addError(new FormError($this->translator->trans('self_service.email_taken', [], 'members')));
            }
        }

        return $this->render('@Members/self_service/me.html.twig', ['form' => $form, 'member' => $member, 'pending' => $this->service->pendingEmail($member)], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/me/email/{token}', name: 'members_me_email', requirements: ['token' => '[A-Za-z0-9_\-]+'], methods: ['GET', 'POST'], options: ['public' => true])]
    public function confirm(string $token, Request $request): Response
    {
        $form = $this->createFormBuilder()->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $result = $this->scope->run(fn() => $this->service->confirmEmail($token));
            $state = match ($result) {
                EmailConfirmation::Confirmed => 'done',
                EmailConfirmation::Taken => 'taken',
                EmailConfirmation::Invalid => 'invalid',
            };

            return $this->render('@Members/self_service/confirm.html.twig', ['state' => $state, 'form' => null], new Response(null, $result === EmailConfirmation::Confirmed ? Response::HTTP_OK : Response::HTTP_GONE));
        }
        if (!$this->service->isOpen($token)) {
            return $this->render('@Members/self_service/confirm.html.twig', ['state' => 'invalid', 'form' => null], new Response(null, Response::HTTP_GONE));
        }

        return $this->render('@Members/self_service/confirm.html.twig', ['state' => 'ask', 'form' => $form]);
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
