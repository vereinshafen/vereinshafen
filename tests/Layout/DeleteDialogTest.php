<?php

namespace Vereinshafen\Tests\Layout;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;

final class DeleteDialogTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    public function testMOD_36_DialogWithItsTexts(): void
    {
        $crawler = $this->renderTwigComponent('Core:DeleteDialog', [
            'id' => 'delete-place',
            'title' => 'Ort löschen',
            'question' => 'Soll der Ort Zeltlager gelöscht werden?',
            'action' => '/places/7/delete'
        ])->crawler();

        $dialog = $crawler->filter('.modal#delete-place');
        self::assertCount(1, $dialog);
        $label = $dialog->attr('aria-labelledby');
        self::assertNotNull($label);
        self::assertSame('Ort löschen', trim($dialog->filter('#' . $label)->text('')));
        $questionAndSentence = '/Soll der Ort Zeltlager gelöscht werden\?\s*Das lässt sich nicht rückgängig machen\./u';
        self::assertMatchesRegularExpression($questionAndSentence, $dialog->text());

        $form = $dialog->filter('form');
        self::assertCount(1, $form);
        self::assertSame('post', strtolower((string) $form->attr('method')));
        self::assertSame('/places/7/delete', $form->attr('action'));
        $token = self::getContainer()->get(CsrfTokenManagerInterface::class)->getToken('submit')->getValue();
        self::assertSame([$token], $form->filter('input[type="hidden"][name="_token"]')->extract(['value']));

        $buttons = $dialog->filter('button')->each(static fn (Crawler $button): string => trim($button->text()));
        self::assertContains('Abbrechen', $buttons);
        self::assertContains('Löschen', $buttons);
        self::assertCount(1, $form->selectButton('Löschen'), 'The confirming button sends the form.');
    }
}
