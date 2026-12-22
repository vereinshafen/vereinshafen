<?php

namespace Vereinshafen\Core\Tests\Calendar;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;
use Vereinshafen\Core\Calendar\CalendarDateType;

final class CalendarDateTypeTest extends KernelTestCase
{
    #[Test]
    public function UI_08_DateFieldOffersCalendar(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        $form = $factory
            ->createNamedBuilder('form', FormType::class, null, ['csrf_protection' => false])
            ->add('plain', CalendarDateType::class)
            ->add('own', CalendarDateType::class, ['attr' => ['data-controller' => 'live-check', 'placeholder' => 'TT.MM.JJJJ']])
            ->getForm();
        $html = $twig
            ->createTemplate('{{ form_widget(form) }}')
            ->render(['form' => $form->createView()]);
        $crawler = new Crawler($html);

        $plain = $crawler->filter('input[name="form[plain]"]');
        self::assertCount(1, $plain);
        self::assertContains('date-picker', self::controllers($plain));
        self::assertSame('numeric', $plain->attr('inputmode'));
        self::assertSame('off', $plain->attr('autocomplete'));

        $own = $crawler->filter('input[name="form[own]"]');
        self::assertCount(1, $own);
        $controllers = self::controllers($own);
        self::assertContains('date-picker', $controllers);
        self::assertContains('live-check', $controllers);
        self::assertSame('numeric', $own->attr('inputmode'));
        self::assertSame('off', $own->attr('autocomplete'));
        self::assertSame('TT.MM.JJJJ', $own->attr('placeholder'));
    }

    /** @return list<string> */
    private static function controllers(Crawler $field): array
    {
        return preg_split('/\s+/', trim((string) $field->attr('data-controller')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
