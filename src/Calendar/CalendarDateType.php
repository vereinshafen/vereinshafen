<?php

namespace Vereinshafen\Core\Calendar;

use DateTimeImmutable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Text field TT.MM.JJJJ; the model value is ?DateTimeImmutable (a calendar date).
 * Impossible dates and years before 1900 (so also two-digit ones) are refused.
 *
 * @extends AbstractType<DateTimeImmutable|null>
 */
final class CalendarDateType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $text = $event->getData();
            if (!is_string($text)) {
                return;
            }
            $text = trim($text);
            if ($text !== '' && (preg_match('/^\d{1,2}\.\d{1,2}\.(\d{4})$/', $text, $m) !== 1 || (int) $m[1] < 1900)) {
                throw new TransformationFailedException('Not a date.');
            }
            $event->setData($text);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'widget' => 'single_text',
            'html5' => false,
            'format' => 'dd.MM.yyyy',
            'input' => 'datetime_immutable',
            // A calendar date is midnight in PHP's own zone, as Doctrine and the field types read it.
            'model_timezone' => date_default_timezone_get(),
            'view_timezone' => date_default_timezone_get(),
            'invalid_message' => $this->translator->trans('date.invalid', [], 'core'),
        ]);
    }

    public function getParent(): string
    {
        return DateType::class;
    }
}
