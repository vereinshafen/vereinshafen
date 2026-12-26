<?php

namespace Vereinshafen\Core\Tests\Dashboard;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKinds;

final class ModuleWidgetsTest extends SelfServiceTestCase
{
    protected static function modules(): array
    {
        return ['members', 'login', 'finance', 'mass_mail'];
    }

    /** @return iterable<string, array{string, string, string, bool}> key, row, label, whether a member with self-service looks */
    public static function widgets(): iterable
    {
        yield 'finance.no_category' => ['finance.no_category', 'cards', 'Buchungen ohne Kategorie', false];
        yield 'finance.no_receipt' => ['finance.no_receipt', 'cards', 'Buchungen ohne Beleg', false];
        yield 'finance.balances' => ['finance.balances', 'boxes', 'Kontostände', false];
        yield 'members.members' => ['members.members', 'cards', 'Mitglieder', false];
        yield 'mass_mail.latest_mailings' => ['mass_mail.latest_mailings', 'boxes', 'Letzte Serienmails', false];
        yield 'members.self_service' => ['members.self_service', 'cards', 'Meine Daten', true];
    }

    #[Test]
    #[DataProvider('widgets')]
    public function UI_09_ModulesBringWidgets(string $key, string $row, string $label, bool $asMember): void
    {
        if ($asMember) {
            $this->storeOwner();
            $this->logInOwner();
        } else {
            self::store(new Account('Girokonto', AccountKinds::BANK, AccessFixture::area(self::getContainer(), 'Verein'), 0, new DateTimeImmutable('2025-01-01')));
        }

        $page = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter(sprintf('[data-dashboard="%s"] [data-widget="%s"]', $row, $key)), sprintf('"%s" is not shown in the row "%s" without an arrangement.', $key, $row));

        $editing = $this->client->request('GET', '/?edit=1');
        $remove = $editing->filter(sprintf('form[action$="/dashboard/widgets/%s/remove"]', $key));
        self::assertCount(1, $remove, sprintf('The editing view has no form to remove "%s".', $key));
        $this->client->submit($remove->form());
        self::assertResponseRedirects('/?edit=1');

        $editing = $this->client->followRedirect();
        self::assertCount(0, $editing->filter(sprintf('[data-widget="%s"]', $key)), sprintf('"%s" is still shown.', $key));
        $offered = $editing->filter(sprintf('select[name="widget"] option[value="%s"]', $key));
        self::assertCount(1, $offered, sprintf('"%s" is not offered after removing it.', $key));
        self::assertSame($label, trim($offered->text()));
    }
}
