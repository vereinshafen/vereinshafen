<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class MembersCardTest extends MembersTestCase
{
    private const string CARD = '[data-dashboard="cards"] #dashboard-members';

    #[Test]
    public function MEM_14_NumbersAndLinks(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf', required: true)->getId();
        foreach (['Ankerberg' => 'anna@example.org', 'Brandt' => 'bert@example.org', 'Claasen' => null] as $lastName => $email) {
            $input = self::input('Svea', $lastName);
            $input->email = $email;
            self::storeMember($input, $email === null ? [] : [$job => 'Lotse']);
        }
        $left = self::input('Jonte', 'Dahl');
        $left->periods = [self::period('-3 years', '-1 year')];
        self::storeMember($left);

        $card = $this->card();
        self::assertStringContainsString('3 Mitglieder', $card->text());
        self::assertStringContainsString('1 ohne E-Mail-Adresse', $card->text());
        self::assertStringNotContainsString('aktiv', $card->text());
        $list = $card->selectLink('Zur Mitgliederliste')->link();
        $hint = $card->selectLink('1 Mitglied fehlt ein Pflichtwert')->link();

        self::assertRows(['Ankerberg', 'Brandt', 'Claasen', 'Dahl'], $this->client->click($list));
        self::assertRows(['Claasen'], $this->client->click($hint));
    }

    #[Test]
    public function MEM_14_NoHintWhenComplete(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf', required: true)->getId();
        $input = self::input('Svea', 'Ankerberg');
        $input->email = 'svea@example.org';
        self::storeMember($input, [$job => 'Lotsin']);

        $card = $this->card();
        self::assertStringContainsString('0 ohne E-Mail-Adresse', $card->text());
        self::assertStringNotContainsString('Pflichtwert', $card->text());
        self::assertCount(1, $card->filter('a'), 'The card has another link than the one to the list.');
    }

    #[Test]
    public function UI_05_CardNeedsTheRight(): void
    {
        $container = self::getContainer();
        $reader = new TestPrincipal('member:2');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), $reader->key(), null);

        foreach ([[$reader, 1], [new TestPrincipal('member:1'), 0]] as [$account, $cards]) {
            $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
            $account->during($this->client, fn() => $this->client->request('GET', '/'));
            self::assertResponseStatusCodeSame(200);
            self::assertCount($cards, $this->client->getCrawler()->filter('#dashboard-members'), $account->key());
        }
    }

    private function card(): Crawler
    {
        $card = $this->client->request('GET', '/')->filter(self::CARD);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $card, 'The dashboard does not show the members card once.');

        return $card;
    }
}
