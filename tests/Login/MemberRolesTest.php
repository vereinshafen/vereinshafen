<?php

namespace Vereinshafen\Core\Tests\Login;

use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\TestRightProvider;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\MembersModule;

final class MemberRolesTest extends LoginTestCase
{
    #[Test]
    public function ROLE_06_GrantAndRevokeOnMemberPage(): void
    {
        $container = self::getContainer();
        // TestRightProvider::READ knows areas, MANAGE does not.
        AccessFixture::role($container, 'Vorstand', [TestRightProvider::MANAGE]);
        AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        AccessFixture::area($container, 'Sommerfest');
        $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org', password: null, withRole: false);
        $path = sprintf('/members/%d', $member->getId());

        $form = self::grantForm($this->client->request('GET', $path));
        $roles = self::selectWith('Vorstand', $form);
        self::assertTrue(self::needsArea(self::option('Festteam', $roles)), 'The role with an area-scoped right does not ask for an area.');
        self::assertFalse(self::needsArea(self::option('Vorstand', $roles)), 'The role without an area-scoped right asks for an area.');
        $areas = self::selectWith('Sommerfest', $form);
        self::assertNotNull(self::option('überall', $areas)->attr('value'));

        $this->grant($path, 'Vorstand', 'überall');
        $this->grant($path, 'Festteam', 'Sommerfest');
        self::assertSame([['Festteam', 'Sommerfest'], ['Vorstand', null]], self::grants($member));

        $shown = self::cardText($this->client->request('GET', $path));
        self::assertMatchesRegularExpression('/Festteam.*Sommerfest.*Vorstand.*überall/su', $shown, 'The card does not show both grants with their area.');

        $festteam = array_values(array_filter(self::service(RoleGranting::class)->grantsOf(self::key($member)), static fn(RoleGrant $grant): bool => $grant->getRole()->getName() === 'Festteam'))[0];
        $page = $this->client->request('GET', $path);
        $revoke = self::rolesCard($page)->filter(sprintf('form[action$="/grants/%d/revoke"]', $festteam->getId()));
        self::assertCount(1, $revoke, 'The grant has no button to revoke it.');
        $this->client->submit($revoke->selectButton('Entziehen')->form());
        self::assertResponseRedirects($path, 303);
        LoginForm::followRedirects($this->client);

        self::assertSame([['Vorstand', null]], self::grants($member));
        $shown = self::cardText($this->client->getCrawler());
        self::assertStringNotContainsString('Festteam', $shown, 'The card still shows the revoked grant.');
        self::assertStringContainsString('Vorstand', $shown);
    }

    #[Test]
    public function ROLE_06_HintWithoutEmail(): void
    {
        $this->switchMemberLogin(true);
        $withAddress = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        $withoutAddress = $this->storeLoginMember('Jan', 'Brandt', null);

        $hint = self::cardText($this->client->request('GET', sprintf('/members/%d', $withoutAddress->getId())));
        self::assertMatchesRegularExpression('/E-Mail-Adresse.*anmelden|anmelden.*E-Mail-Adresse/siu', $hint, 'The card does not say that the member cannot log in without an e-mail address.');

        $none = self::cardText($this->client->request('GET', sprintf('/members/%d', $withAddress->getId())));
        self::assertStringNotContainsString('E-Mail-Adresse', $none, 'The card gives the hint for a member with an address.');
    }

    #[Test]
    public function ROLE_07_MemberGrantsOnMemberPage(): void
    {
        $this->switchMemberLogin(true);
        $actor = $this->storeLoginMember('Gesa', 'Brandt', 'gesa@example.org');
        $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org', password: null, withRole: false);
        $container = self::getContainer();
        // TestRightProvider::READ knows areas, MANAGE does not.
        $festteam = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);
        $kasse = AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]);
        $nord = AccessFixture::area($container, 'Nord');
        $sued = AccessFixture::area($container, 'Süd');
        $leitung = self::service(RoleService::class)->create('Bereichsleitung', ['core.roles.grant'], false, [(int) $festteam->getId()]);
        AccessFixture::grant($container, $leitung, self::key($actor), $nord);
        AccessFixture::grant($container, AccessFixture::role($container, 'Mitgliederblick', [MembersModule::READ]), self::key($actor), null);
        $inArea = AccessFixture::grant($container, $festteam, self::key($member), $nord);
        $otherArea = AccessFixture::grant($container, $festteam, self::key($member), $sued);
        $everywhere = AccessFixture::grant($container, $festteam, self::key($member), null);
        $unselected = AccessFixture::grant($container, $kasse, self::key($member), null);

        $this->logIn('gesa@example.org');
        $page = $this->client->request('GET', sprintf('/members/%d', $member->getId()));
        self::assertResponseStatusCodeSame(200);

        $form = self::grantForm($page);
        $roles = self::optionTexts(self::selectWith('Festteam', $form));
        foreach (['Kasse', 'Bereichsleitung', 'Mitgliederblick', self::LOGIN_ROLE] as $other) {
            self::assertNotContains($other, $roles, sprintf('The grant form offers the role "%s" outside the selection.', $other));
        }
        $areas = self::optionTexts(self::selectWith('Nord', $form));
        foreach (['Süd', 'überall'] as $other) {
            self::assertNotContains($other, $areas, sprintf('The grant form offers "%s" outside the own area.', $other));
        }

        $card = self::rolesCard($page);
        $revocable = [$inArea->getId() => true, $otherArea->getId() => false, $everywhere->getId() => false, $unselected->getId() => false];
        foreach ($revocable as $grantId => $shown) {
            self::assertCount(
                $shown ? 1 : 0,
                $card->filter(sprintf('form[action$="/grants/%d/revoke"]', $grantId)),
                sprintf('The grant %d %s "Entziehen".', $grantId, $shown ? 'has no' : 'offers'),
            );
        }
    }

    #[Test]
    public function SEC_02_RevokeOnlyOnTheOwnersPage(): void
    {
        $container = self::getContainer();
        $festteam = AccessFixture::role($container, 'Festteam', [TestRightProvider::MANAGE]);
        $owner = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org', password: null, withRole: false);
        $other = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org', password: null, withRole: false);
        $ownGrant = AccessFixture::grant($container, $festteam, self::key($owner), null);
        $otherGrant = AccessFixture::grant($container, $festteam, self::key($other), null);

        $page = $this->client->request('GET', sprintf('/members/%d', $owner->getId()));
        $revoke = self::rolesCard($page)->filter(sprintf('form[action$="/grants/%d/revoke"]', $ownGrant->getId()));
        self::assertCount(1, $revoke, 'The grant has no button to revoke it.');
        $form = $revoke->selectButton('Entziehen')->form();
        // The owner's revoke, with its token, aimed at the grant of the other member.
        $uri = (string) preg_replace('#/grants/\d+/revoke$#', sprintf('/grants/%d/revoke', $otherGrant->getId()), $form->getUri());

        $this->client->request('POST', $uri, $form->getPhpValues());
        self::assertResponseStatusCodeSame(404);
        self::assertSame([['Festteam', null]], self::grants($other), 'The grant of the other member was revoked.');
    }

    /** Grants the role for the area, both chosen by their text, through the form of the card. */
    private function grant(string $path, string $role, string $area): void
    {
        $formNode = self::grantForm($this->client->request('GET', $path));
        $form = $formNode->form();
        $roles = self::selectWith($role, $formNode);
        self::choose($form, $roles, $role);
        $areas = self::selectWith($area, $formNode);
        self::choose($form, $areas, $area);

        $this->client->submit($form);
        self::assertResponseRedirects($path, 303);
        LoginForm::followRedirects($this->client);
        self::assertSame(0, $this->client->getCrawler()->filter('.alert-danger')->count(), 'The grant was refused.');
    }

    private static function choose(Form $form, Crawler $select, string $text): void
    {
        $field = $form->get((string) $select->attr('name'));
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select((string) self::option($text, $select)->attr('value'));
    }

    private static function rolesCard(Crawler $page): Crawler
    {
        $cards = $page->filter('.card')->reduce(static fn(Crawler $card): bool => $card->filter('.card-title')->count() > 0 && trim($card->filter('.card-title')->first()->text()) === 'Rollen');
        self::assertCount(1, $cards, 'The member page has no card "Rollen".');

        return $cards;
    }

    private static function grantForm(Crawler $page): Crawler
    {
        $form = self::rolesCard($page)->filter('form[action$="/grants"]');
        self::assertCount(1, $form, 'The card "Rollen" has no form to grant a role.');

        return $form;
    }

    /** The text of the card "Rollen" without its grant form, whose choices name every role and area. */
    private static function cardText(Crawler $page): string
    {
        $card = self::rolesCard($page)->getNode(0);
        self::assertInstanceOf(DOMElement::class, $card);
        $copy = $card->cloneNode(true);
        self::assertInstanceOf(DOMElement::class, $copy);
        foreach ((new Crawler($copy))->filter('form[action$="/grants"]') as $form) {
            $form->parentNode?->removeChild($form);
        }

        return (string) preg_replace('/\s+/u', ' ', $copy->textContent);
    }

    /** The select of the form that offers an option with this text. */
    private static function selectWith(string $text, Crawler $form): Crawler
    {
        $selects = $form->filter('select')->reduce(static fn(Crawler $select): bool => $select->filter('option')->reduce(static fn(Crawler $option): bool => trim($option->text()) === $text)->count() > 0);
        self::assertCount(1, $selects, sprintf('No choice of the grant form offers "%s".', $text));

        return $selects;
    }

    private static function option(string $text, Crawler $select): Crawler
    {
        $options = $select->filter('option')->reduce(static fn(Crawler $option): bool => trim($option->text()) === $text);
        self::assertCount(1, $options, sprintf('The choice offers "%s" not exactly once.', $text));

        return $options;
    }

    /** @return list<string> the texts of the options of the choice */
    private static function optionTexts(Crawler $select): array
    {
        return $select->filter('option')->each(static fn(Crawler $option): string => trim($option->text()));
    }

    /** Whether the option of a role marks it as one that asks for an area. */
    private static function needsArea(Crawler $option): bool
    {
        $value = $option->attr('data-needs-area');

        return $value !== null && !in_array(strtolower($value), ['0', 'false'], true);
    }

    /** @return list<array{string, string|null}> the stored grants of the member: role name and area name */
    private static function grants(Member $member): array
    {
        self::service(EntityManagerInterface::class)->clear();

        return array_map(
            static fn(RoleGrant $grant): array => [$grant->getRole()->getName(), $grant->getArea()?->getName()],
            self::service(RoleGranting::class)->grantsOf(self::key($member)),
        );
    }
}
