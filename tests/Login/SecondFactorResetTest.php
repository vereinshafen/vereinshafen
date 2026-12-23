<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Security\PrincipalNames;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\MembersModule;

/**
 * Resetting a member's second factor on the member's page: a member who may see members logs in, with or without
 * the right "Zweiten Faktor zurücksetzen", and looks at a member with an authenticator app and recovery codes.
 */
final class SecondFactorResetTest extends LoginTestCase
{
    private const string ACTOR_EMAIL = 'gesa@example.org';
    private const string MEMBER_EMAIL = 'svea@example.org';
    private const string RESET_LABEL = 'Zweiten Faktor zurücksetzen';
    private const string REMOVED = 'core.second_factor_removed';

    #[Test]
    public function IAM_19_ResetOnMemberPage(): void
    {
        $member = $this->memberWithFactor();
        $this->logInActor([MembersModule::READ, CoreRights::SECOND_FACTOR_RESET]);
        $path = sprintf('/members/%d', $member->getId());

        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $reset = self::resetForm($page);
        self::assertCount(1, $reset, 'The member\'s page offers no reset of the second factor.');
        self::assertStringContainsString(self::RESET_LABEL, $reset->text(), 'The reset is not labelled "' . self::RESET_LABEL . '".');
        $this->client->submit($reset->form());
        self::assertResponseRedirects($path, 303);
        LoginForm::followRedirects($this->client);

        $container = self::getContainer();
        self::assertSame(0, SecondFactorFixture::factorCount($container, self::key($member)), 'The member\'s factor is still stored.');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount($container, self::key($member)), 'The member\'s recovery codes are still stored.');
        self::assertContains(self::removedSubject(self::key($member)), self::subjectsTo(self::MEMBER_EMAIL), 'The member got no mail about the reset.');

        $this->logIn(self::MEMBER_EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member does not get in with the password alone after the reset.');
    }

    #[Test]
    public function IAM_19_ResetNeedsRight(): void
    {
        $member = $this->memberWithFactor();
        $this->logInActor([MembersModule::READ]);

        $page = $this->client->request('GET', sprintf('/members/%d', $member->getId()));
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, self::resetForm($page), 'The member\'s page offers the reset without the right.');
        self::assertStringNotContainsString(self::RESET_LABEL, $page->filter('body')->text(), 'The member\'s page shows the reset without the right.');

        $this->client->request('POST', sprintf('/login/members/%d/second-factor/reset', $member->getId()));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), self::key($member)), 'The factor was removed without the right.');
    }

    /** A member with password, an authenticator app and recovery codes; the password alone does not log the member in. */
    private function memberWithFactor(): Member
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::MEMBER_EMAIL);
        $container = self::getContainer();
        SecondFactorFixture::totp($container, self::key($member));
        SecondFactorFixture::recoveryCodes($container, self::key($member));

        $this->logIn(self::MEMBER_EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The member with a factor gets in with the password alone.');

        return $member;
    }

    /**
     * Logs in a member holding a role with the rights.
     *
     * @param list<string> $rights
     */
    private function logInActor(array $rights): void
    {
        $actor = $this->storeLoginMember('Gesa', 'Brandt', self::ACTOR_EMAIL);
        $container = self::getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Mitgliederpflege', $rights), self::key($actor), null);
        $this->logIn(self::ACTOR_EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The acting member is not logged in.');
    }

    private static function resetForm(Crawler $page): Crawler
    {
        return $page->filter('form[action$="/second-factor/reset"]');
    }

    private static function removedSubject(string $key): string
    {
        return self::service(MailTemplates::class)->render(self::REMOVED, ['name' => self::service(PrincipalNames::class)->of($key)])[0];
    }

    /** @return list<string> the subjects of the queued mails to the address */
    private static function subjectsTo(string $address): array
    {
        return array_map('strval', self::connection()->fetchFirstColumn(
            'SELECT subject FROM core__mail_message WHERE LOWER(recipient) LIKE ? ORDER BY id',
            ['%' . strtolower($address) . '%'],
        ));
    }
}
