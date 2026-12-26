<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingSettings;
use Vereinshafen\MassMail\MailingSettingsType;
use Vereinshafen\MassMail\MassMailModule;

/** The days ended mass mails are kept: set with mass_mail.configure, by the rules of MailingSettingsType. */
final class MailingSettingsTest extends MassMailTestCase
{
    /** @return iterable<string, array{string, bool}> the right of the account, whether it is served */
    public static function callers(): iterable
    {
        yield 'by an account holding only mass_mail.send' => [MassMailModule::SEND, false];
        yield 'by an account holding mass_mail.configure' => [MassMailModule::CONFIGURE, true];
    }

    #[Test]
    #[DataProvider('callers')]
    public function SEC_27_Rights(string $right, bool $served): void
    {
        $settings = self::keptFor30Days();
        ActsAs::account(self::getContainer(), 'konto', [$right]);

        $refused = false;
        try {
            $settings->saveKeepDays(10);
        } catch (AccessDeniedException) {
            $refused = true;
        }

        self::assertSame(!$served, $refused, $served ? 'The call was refused.' : 'The call was served.');
        self::assertSame($served ? 10 : 30, $settings->keepDays());
    }

    /** @return iterable<string, array{?int}> the days */
    public static function days(): iterable
    {
        yield '-1' => [-1];
        yield '3651' => [3651];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('days')]
    public function SEC_28_RefusedLikeForm(?int $days): void
    {
        $settings = self::keptFor30Days();
        ActsAs::account(self::getContainer(), 'einrichter', [MassMailModule::CONFIGURE]);

        if ($days === null) {
            $settings->saveKeepDays(null);
            self::assertNull($settings->keepDays());

            return;
        }
        $shown = self::formErrors(MailingSettingsType::class, null, [], ['keep_days' => (string) $days], 'keep_days');

        self::assertInputRefused('keep_days', $shown, static fn() => $settings->saveKeepDays($days));

        self::assertSame(30, $settings->keepDays(), 'The refused call changed the setting.');
    }

    private static function keptFor30Days(): MailingSettings
    {
        $settings = self::service(MailingSettings::class);
        ActsAs::bySystem(self::getContainer(), static fn() => $settings->saveKeepDays(30));
        self::assertSame(30, $settings->keepDays());

        return $settings;
    }
}
