<?php

namespace Vereinshafen\Core\Tests\Menu;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Vereinshafen\Core\Tests\Support\BackLinks;

final class BackLinkTest extends KernelTestCase
{
    use BackLinks;

    #[Test]
    public function UI_10_BackLinkAboveTitle(): void
    {
        self::bootKernel();
        $request = new Request();
        $request->attributes->set('_route', 'core_dashboard');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push($request);

        $page = '{% extends "layout.html.twig" %}{% block title %}Buchung bearbeiten{% endblock %}';
        $back = '{% block back %}<twig:Core:BackLink href="/finance/bookings/7" label="Strom März" />{% endblock %}';

        self::assertBackLink(self::render($page . $back), '/finance/bookings/7', 'Strom März');
        self::assertNoBackLink(self::render($page));

        self::assertBackLink(self::render('<twig:Core:PageHeader title="Neue Kategorie" back="/finance/categories" backLabel="Kategorien" />'), '/finance/categories', 'Kategorien');
        self::assertNoBackLink(self::render('<twig:Core:PageHeader title="Kategorien" />'));
    }

    private static function render(string $template): Crawler
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        return new Crawler($twig->createTemplate($template)->render());
    }
}
