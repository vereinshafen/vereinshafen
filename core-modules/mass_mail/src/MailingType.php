<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Mail\MailHtmlType;

/**
 * The form of a mass mail, named "mailing": subject, body, who and the ticked statuses and ranks.
 * Its data is an array with the keys subject, body, who ('all'|'selection'), status and rank (lists of ids).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailingType extends AbstractType
{
    public function __construct(private readonly RecipientFinder $finder, private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $placeholders = [];
        foreach (Placeholders::NAMES as $name) {
            $placeholders['{{' . $name . '}}'] = $this->translator->trans('compose.placeholder_' . $name, [], 'mass_mail');
        }
        $builder
            ->add('subject', TextType::class, [
                'label' => 'compose.subject',
                'constraints' => [new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(max: 255), new Assert\Callback(self::checkPlaceholders(...))],
            ])
            ->add('body', MailHtmlType::class, [
                'label' => 'compose.body',
                'trim' => false,
                'placeholders' => $placeholders,
                'constraints' => [new Assert\NotBlank(normalizer: 'trim'), new Assert\Callback(self::checkBody(...))],
            ])
            ->add('who', ChoiceType::class, ['label' => 'compose.who', 'expanded' => true, 'choices' => ['compose.who_all' => 'all', 'compose.who_selection' => 'selection']])
            ->add('status', ChoiceType::class, ['label' => 'compose.status', 'expanded' => true, 'multiple' => true, 'required' => false, 'choices' => array_flip($options['statuses']), 'choice_translation_domain' => false])
            ->add('rank', ChoiceType::class, ['label' => 'compose.rank', 'expanded' => true, 'multiple' => true, 'required' => false, 'choices' => array_flip($options['ranks']), 'choice_translation_domain' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'mass_mail',
            'statuses' => [],
            'ranks' => [],
            'constraints' => [new Assert\Callback($this->checkRecipients(...))],
        ]);
        $resolver->setAllowedTypes('statuses', 'array');
        $resolver->setAllowedTypes('ranks', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'mailing';
    }

    /** The selection of the data of the form. */
    public static function selectionOf(mixed $data): RecipientSelection
    {
        $data = is_array($data) ? $data : [];
        $ids = static fn(mixed $values): array => array_values(array_map('intval', is_array($values) ? $values : []));

        return new RecipientSelection(($data['who'] ?? 'all') === 'all', $ids($data['status'] ?? []), $ids($data['rank'] ?? []));
    }

    private static function checkBody(mixed $text, ExecutionContextInterface $context): void
    {
        $problems = MailHtml::placeholderProblems((string) $text, Placeholders::NAMES);
        if ($problems !== []) {
            $context->buildViolation('compose.unknown_placeholder')
                ->setTranslationDomain('mass_mail')
                ->setParameter('{{ names }}', implode(', ', $problems))
                ->addViolation();
        }
    }

    private static function checkPlaceholders(mixed $text, ExecutionContextInterface $context): void
    {
        $unknown = Placeholders::unknownIn((string) $text);
        if ($unknown !== []) {
            $context->buildViolation('compose.unknown_placeholder')
                ->setTranslationDomain('mass_mail')
                ->setParameter('{{ names }}', implode(', ', array_map(static fn(string $name): string => '{{' . $name . '}}', $unknown)))
                ->addViolation();
        }
    }

    private function checkRecipients(mixed $data, ExecutionContextInterface $context): void
    {
        $selection = self::selectionOf($data);
        if (!$selection->all && $selection->statusIds === [] && $selection->rankIds === []) {
            $context->buildViolation('compose.nothing_ticked')->setTranslationDomain('mass_mail')->addViolation();
        } elseif ($this->finder->find($selection)->reachable === []) {
            $context->buildViolation('compose.no_recipient')->setTranslationDomain('mass_mail')->addViolation();
        }
    }
}
