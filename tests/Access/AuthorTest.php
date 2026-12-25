<?php

namespace Vereinshafen\Core\Tests\Access;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MassMailModule;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberChange;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\MembersModule;

final class AuthorTest extends MassMailTestCase
{
    use InteractsWithLiveComponents;

    /** An account that is not the administrator, who is logged in in the client and must not become the author. */
    private const string ACCOUNT = 'member:42';

    /** @return iterable<string, array{string}> */
    public static function writes(): iterable
    {
        yield 'a member changed through the member page by an account is logged as that account' => ['member'];
        yield 'a mass mail draft saved through the Compose component by an account is created by that account' => ['draft'];
    }

    #[Test]
    #[DataProvider('writes')]
    public function SEC_22_AuthorIsWhoActs(string $case): void
    {
        $container = self::getContainer();
        $account = new TestPrincipal(self::ACCOUNT);
        $rights = $case === 'member' ? [MembersModule::READ, MembersModule::WRITE] : [MembersModule::READ, MassMailModule::SEND];
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftführung', $rights), $account->key(), null);

        if ($case === 'member') {
            $member = self::storeMember(self::input('Svea', 'Ankerberg'));
            $id = (int) $member->getId();
            $form = $this->client->request('GET', sprintf('/members/%d/edit', $id))->selectButton('Speichern')->form(['city' => 'Kiel']);
            $account->during($this->client, fn() => $this->client->submit($form));
            self::assertResponseRedirects(sprintf('/members/%d', $id));

            $entityManager = self::service(EntityManagerInterface::class);
            $entityManager->clear();
            $authors = [];
            foreach ($entityManager->getRepository(MemberChange::class)->findAll() as $entry) {
                if ($entry->getMemberId() === $id && in_array('city', $entry->getFields(), true)) {
                    $authors[] = $entry->getPrincipalKey();
                }
            }
            self::assertSame([self::ACCOUNT], $authors, 'The change of the member is logged with another author.');
        } else {
            self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
            $account->during($this->client, function (): void {
                $compose = $this->createLiveComponent('MassMail:Compose', [], $this->client);
                foreach (['subject' => 'Sommerfest', 'body' => 'Moin {{name}}!'] as $field => $value) {
                    $compose->set('mailing.' . $field, $value);
                    self::assertResponseStatusCodeSame(200);
                }
                $this->assertComponentDispatchBrowserEvent($compose->call('confirm'), 'mass-mail:confirm');
            });

            self::assertSame(self::ACCOUNT, self::stored(Mailing::class, ['subject' => 'Sommerfest'])->getCreatedBy(), 'The draft is created by another author.');
        }
    }

    #[Test]
    public function SEC_22_NobodyActingIsRefused(): void
    {
        // A request with nobody logged in: on the command line without a request, the system acts.
        self::service(TokenStorageInterface::class)->setToken(null);
        self::service(RequestStack::class)->push(Request::create('/'));
        $service = self::service(MemberService::class);

        try {
            $service->create(self::input('Svea', 'Ankerberg'));
            self::fail('A write by nobody was not refused.');
        } catch (AccessDeniedException) {
            self::assertCount(0, self::service(EntityManagerInterface::class)->getRepository(Member::class)->findAll(), 'A member was stored by nobody.');
        }
    }
}
