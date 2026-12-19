<?php

namespace Vereinshafen\Fixture\Beta;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Vereinshafen\Fixture\Alpha\ItemType;

/** Adds the field beta_nickname to the form of alpha. */
final class ItemTypeExtension extends AbstractTypeExtension
{
    public function __construct(private readonly ReceivedNicknames $received)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        yield ItemType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('beta_nickname', TextType::class, [
            'label' => 'nickname',
            'translation_domain' => 'beta',
            'mapped' => false,
            'required' => false,
        ]);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (PostSubmitEvent $event): void {
            $this->received->values[] = (string) $event->getForm()->get('beta_nickname')->getData();
        });
    }
}
