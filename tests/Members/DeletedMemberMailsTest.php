<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberService;

final class DeletedMemberMailsTest extends MembersTestCase
{
    #[Test]
    public function MEM_07_EveryMailToTheMemberIsDeleted(): void
    {
        self::saveMailSettings();
        // Bert has the same address as Ana.
        foreach (['Ana', 'Bert "Bertie"'] as $firstName) {
            $input = self::input($firstName, 'Ankerberg');
            $input->email = 'ana@example.org';
            self::storeMember($input);
        }

        self::queueMail('ana@example.org', 'Ana Ankerberg');
        self::setMailState(self::queueMail('ana@example.org', 'Ana Ankerberg', 'alpha:7'), MailState::Sending);
        self::setMailState(self::queueMail('ANA@Example.org', 'Ana Ankerberg', 'mass_mail:7'), MailState::Sent);
        self::setMailState(self::queueMail('ana@example.org', 'Ana Ankerberg'), MailState::Failed);
        self::queueMail('ana@example.org');
        $kept = [
            self::queueMail('ana@example.org', 'Bert "Bertie" Ankerberg'),
            self::queueMail('hana@example.org', 'Hana Holm'),
            self::queueMail('hana@example.org'),
        ];

        self::service(MemberService::class)->delete(self::stored(Member::class, ['firstName' => 'Ana']));
        self::assertSame($kept, self::mailIds());

        self::runCron();
        self::assertSame(['ana@example.org', 'hana@example.org', 'hana@example.org'], self::sentTo());
        self::assertSame($kept, self::mailIds());
    }

    /** @return int the id of the mail in the outbox */
    private static function queueMail(string $address, string $name = '', ?string $reference = null): int
    {
        return self::service(MailService::class)->send(new MailAddress($address, $name), 'Moin', 'Hallo', $reference);
    }
}
