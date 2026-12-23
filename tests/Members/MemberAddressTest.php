<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\MembersModule;

final class MemberAddressTest extends SelfServiceTestCase
{
    private const string NEW_EMAIL = 'neu@example.net';
    private const string EDITOR_EMAIL = 'jan@example.org';

    /** @return iterable<string, array{string}> who changes the address */
    public static function changes(): iterable
    {
        yield 'administrator, member without an account' => ['administrator'];
        yield 'editor holding "Mitglieder bearbeiten", member with an account' => ['editor'];
        yield 'member confirms through SELF-02' => ['member'];
    }

    #[Test]
    #[DataProvider('changes')]
    public function MEM_17_OldAddressIsTold(string $case): void
    {
        if ($case === 'member') {
            $member = $this->storeOwner();
            $this->logInOwner();
            $this->saveOwnData(['email' => self::NEW_EMAIL]);
            $this->confirmWith(self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX));

            self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The confirmed address does not hold.');
            self::assertCount(1, self::mailsTo(self::OWNER_EMAIL), 'The old address got more than the notice of SELF-02.');

            return;
        }

        if ($case === 'administrator') {
            $old = 'piet@example.org';
            $member = $this->storeLoginMember('Piet', 'Brandt', $old, password: null, withRole: false);
        } else {
            $old = self::OWNER_EMAIL;
            $member = $this->storeOwner(selfService: false);
            $editor = $this->storeLoginMember('Jan', 'Kluge', self::EDITOR_EMAIL);
            $container = self::getContainer();
            AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', [MembersModule::READ, MembersModule::WRITE]), self::key($editor), null);
            $this->logIn(self::EDITOR_EMAIL);
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The editor cannot log in.');
        }

        $this->save(sprintf('/members/%d/edit', $member->getId()), ['email' => self::NEW_EMAIL]);
        self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));

        self::assertSame(self::NEW_EMAIL, self::stored(Member::class, ['id' => $member->getId()])->getEmail(), 'The new address does not hold at once.');
        $notices = self::mailsTo($old);
        self::assertCount(1, $notices, 'The old address did not get exactly one notice.');
        self::assertStringContainsStringIgnoringCase(self::NEW_EMAIL, $notices[0], 'The notice does not name the new address.');
    }
}
