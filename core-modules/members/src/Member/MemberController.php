<?php

namespace Vereinshafen\Members\Member;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Members\Field\CustomValue;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\MembersModule;

#[IsGranted(MembersModule::READ)]
final class MemberController extends AbstractController
{
    public function __construct(
        private readonly MemberDirectory $directory,
        private readonly FieldRepository $fields,
        private readonly MemberRepository $members,
        private readonly MemberChangeLog $log,
    ) {
    }

    #[Route('', name: 'members_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('@Members/member/index.html.twig', ['counts' => $this->directory->counts(), 'left' => $this->members->countLeft()]);
    }

    #[Route('/{id}', name: 'members_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        try {
            $member = $this->directory->get($id);
        } catch (MemberNotFoundException) {
            throw $this->createNotFoundException();
        }
        $custom = [];
        foreach ($this->fields->ordered() as $field) {
            $custom[] = ['label' => $field->getLabel(), 'value' => new CustomValue($field->getType(), $member->custom[$field->getKey()])];
        }
        $country = $member->country !== null && Countries::exists($member->country) ? Countries::getName($member->country, 'de') : $member->country;

        return $this->render('@Members/member/show.html.twig', ['member' => $member, 'custom' => $custom, 'country' => $country, 'changes' => $this->log->rows($id)]);
    }
}
