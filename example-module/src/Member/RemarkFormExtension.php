<?php

namespace Vereinshafen\Example\Member;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\Length;
use Vereinshafen\Example\Remark;
use Vereinshafen\Members\Member\MemberType;

/** Adds the field "Bemerkung" to the member form. */
final class RemarkFormExtension extends AbstractTypeExtension
{
    public function __construct(private readonly EntityManagerInterface $entities, private readonly RemarkCarrier $carrier)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [MemberType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $memberId = $options['member_id'];
        $remark = $memberId === null ? null : $this->entities->find(Remark::class, $memberId);
        $builder->add('example_remark', TextType::class, [
            'label' => 'remark.label',
            'translation_domain' => 'example',
            'mapped' => false,
            'required' => false,
            'data' => $remark?->getText() ?? '',
            'empty_data' => '',
            'constraints' => [new Length(max: 255)],
        ]);
        // Below the default priority: only then does isValid() know about the other fields.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($memberId): void {
            $form = $event->getForm();
            if ($form->isValid()) {
                $this->carrier->put($memberId, (string) $form->get('example_remark')->getData());
            }
        }, -10);
    }
}
