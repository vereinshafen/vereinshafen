<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\MembersModule;
use Vereinshafen\Members\SelfService\EmailConfirmation;
use Vereinshafen\Members\SelfService\SelfInput;
use Vereinshafen\Members\SelfService\SelfService;
use Vereinshafen\Members\SelfService\SelfType;

/** The own data is the member's own: saved only by the member's account while the switch is on, by the rules of SelfType. */
final class OwnDataTest extends SelfServiceTestCase
{
    private const string NEW_EMAIL = 'svea.neu@example.org';

    /**
     * @return iterable<string, array{string, Closure(ContainerInterface, Member): void, bool, bool}>
     *                                                                                                the method, who acts (given the member), the switch on, whether it is served
     */
    public static function callers(): iterable
    {
        $own = static function (ContainerInterface $container, Member $member): void {
            ActsAs::account($container, self::key($member));
        };
        $otherWriter = static function (ContainerInterface $container, Member $member): void {
            $other = self::storeMember(self::input('Jan', 'Brandt'));
            ActsAs::account($container, self::key($other), [MembersModule::WRITE]);
        };
        $administrator = static function (ContainerInterface $container, Member $member): void {
            ActsAs::administrator($container);
        };
        $system = static function (ContainerInterface $container, Member $member): void {
            ActsAs::system($container);
        };

        yield 'save by the own account, switch on' => ['save', $own, true, true];
        yield 'save by another member holding members.write' => ['save', $otherWriter, true, false];
        yield 'save by the administrator' => ['save', $administrator, true, false];
        yield 'save by the system' => ['save', $system, true, false];
        yield 'save by the own account, switch off' => ['save', $own, false, false];
        yield 'confirmEmail by the own account' => ['confirmEmail', $own, true, false];
        yield 'confirmEmail by the system' => ['confirmEmail', $system, true, true];
    }

    /** @param Closure(ContainerInterface, Member): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_25_OwnAccount(string $method, Closure $actAs, bool $on, bool $served): void
    {
        $member = $this->storeOwner(selfService: $on);
        $token = '';
        if ($method === 'confirmEmail') {
            self::saveMailSettings();
            $this->logInOwner();
            $this->saveOwnData(['email' => self::NEW_EMAIL]);
            self::assertResponseRedirects(self::PAGE);
            $token = substr(self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX), strlen(self::LINK_PREFIX));
        }
        // After the requests above: a request boots a new container, which the acting and the service must share.
        $container = self::getContainer();
        $service = self::service(SelfService::class);
        $owner = self::owner($member);
        $actAs($container, $owner);
        $before = self::membersState();

        $refused = false;
        $result = null;
        try {
            if ($method === 'save') {
                $input = SelfInput::of($owner);
                $input->nickname = 'Svenni';
                $service->save($owner, $input, []);
            } else {
                $result = $service->confirmEmail($token);
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if (!$served) {
            self::assertTrue($refused, 'The call was served.');
            self::assertSame($before, self::membersState(), 'The refused call changed something.');
            if ($method === 'confirmEmail') {
                self::assertTrue(ActsAs::bySystem($container, static fn(): bool => $service->isOpen($token)), 'The refused confirmation used up the link.');
            }

            return;
        }
        self::assertFalse($refused, 'The call was refused.');
        if ($method === 'save') {
            self::assertSame('Svenni', self::owner($member)->getNickname(), 'The own data was not saved.');
            $authors = self::connection()->fetchFirstColumn('SELECT principal_key FROM members__change WHERE member_id = ? ORDER BY id DESC', [$member->getId()]);
            self::assertSame(self::key($member), $authors[0] ?? null, 'The change log does not name the member.');

            return;
        }
        self::assertSame(EmailConfirmation::Confirmed, $result);
        self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The new address was not stored.');
    }

    /**
     * @return iterable<string, array{?array<string, string>, string, Closure(SelfInput): void}>
     *                                                                                           what the form gets besides the address (null: a value for a field the member may not edit,
     *                                                                                           not compared with the form), the field, the same change of the service's input
     */
    public static function inputs(): iterable
    {
        yield 'nickname too long' => [['nickname' => str_repeat('a', 101)], 'nickname', static function (SelfInput $input): void {
            $input->nickname = str_repeat('a', 101);
        }];
        yield 'e-mail blank' => [['email' => ''], 'email', static function (SelfInput $input): void {
            $input->email = '';
        }];
        yield 'e-mail malformed' => [['email' => 'svea(at)example.org'], 'email', static function (SelfInput $input): void {
            $input->email = 'svea(at)example.org';
        }];
        yield 'a value for a custom field without member_editable' => [null, 'custom', static function (SelfInput $input): void {
        }];
    }

    /**
     * @param array<string, string>|null $submitted
     * @param Closure(SelfInput): void   $change
     */
    #[Test]
    #[DataProvider('inputs')]
    public function SEC_26_RefusedLikeForm(?array $submitted, string $field, Closure $change): void
    {
        $custom = [];
        if ($submitted === null) {
            $note = (int) self::storeOwnField('notiz', 'Notiz des Vorstands', false)->getId();
            $field = 'custom.f' . $note;
            $custom = [$note => 'Alles beglichen'];
        }
        $member = $this->storeOwner();
        $shown = $submitted === null ? null : self::formErrors(SelfType::class, SelfInput::of(self::owner($member)), [], $submitted + ['email' => self::OWNER_EMAIL], $field);
        $owner = self::owner($member);
        $input = SelfInput::of($owner);
        $change($input);
        $service = self::service(SelfService::class);
        ActsAs::account(self::getContainer(), self::key($member));

        self::assertInputRefused($field, $shown, static fn(): mixed => $service->save($owner, $input, $custom));
    }

    #[Test]
    public function SEC_26_MissingRequiredNotEditable(): void
    {
        $required = (int) self::store(new Field('lizenz', 'Lizenznummer', FieldType::Text, [], 1, true, true, false))->getId();
        $member = $this->storeOwner();
        $owner = self::owner($member);
        $input = SelfInput::of($owner);
        $input->street = 'Hafenweg 3';
        ActsAs::account(self::getContainer(), self::key($member));

        self::service(SelfService::class)->save($owner, $input, []);

        self::assertSame('Hafenweg 3', self::owner($member)->getStreet(), 'The own address was not saved.');
        self::assertArrayNotHasKey($required, self::storedValues()[(int) $member->getId()] ?? [], 'The empty required field got a value.');
    }
}
