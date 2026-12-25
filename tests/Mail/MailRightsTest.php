<?php

namespace Vereinshafen\Core\Tests\Mail;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Mail\MailLimit;
use Vereinshafen\Core\Mail\MailLimitPeriod;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class MailRightsTest extends MembersTestCase
{
    private const string RIGHT = 'core.mail.manage';
    private const string TEMPLATE = 'core.test';

    protected static function modules(): array
    {
        return [];
    }

    /**
     * Each case: what the system prepares (its result is passed on), the step under test, and what
     * the step changes.
     *
     * @return iterable<string, array{Closure(): mixed, Closure(mixed): mixed, Closure(mixed): mixed}>
     */
    public static function steps(): iterable
    {
        $nothing = static fn(): mixed => null;
        $settings = static fn(): MailSettingsStore => self::service(MailSettingsStore::class);
        $frames = static fn(): MailFrameStore => self::service(MailFrameStore::class);
        $templates = static fn(): MailTemplates => self::service(MailTemplates::class);
        $mails = static fn(): MailService => self::service(MailService::class);
        $template = static function () use ($templates): array {
            $template = $templates()->get(self::TEMPLATE);

            return [$template->subject, $template->body, $template->edited];
        };
        $failedMail = static function () use ($mails): int {
            self::saveMailSettings();
            $id = $mails()->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo');
            self::setMailState($id, MailState::Failed);

            return $id;
        };
        $mailState = static fn(int $id): mixed => self::connection()->fetchOne('SELECT state FROM core__mail_message WHERE id = ?', [$id]);

        yield 'MailSettingsStore save' => [
            $nothing,
            static fn() => $settings()->save(new MailSettings('neu.example.org', 465, MailEncryption::Tls, '', '', 'vorstand@example.org', 'Vorstand'), false),
            static fn() => $settings()->load(),
        ];
        yield 'MailSettingsStore saveLimit' => [
            $nothing,
            static fn() => $settings()->saveLimit(new MailLimit(50, MailLimitPeriod::Hour)),
            static fn() => $settings()->limit(),
        ];
        yield 'MailSettingsStore saveKeepSentDays' => [
            $nothing,
            static fn() => $settings()->saveKeepSentDays(30),
            static fn() => $settings()->keepSentDays(),
        ];
        yield 'MailFrameStore save' => [
            $nothing,
            static fn() => $frames()->save(new MailFrame('<p>Segelverein</p>', '<p>Hafenstraße 1</p>')),
            static fn() => $frames()->frame(),
        ];
        yield 'MailFrameStore saveLogo' => [
            $nothing,
            static fn() => $frames()->saveLogo(self::logo()),
            static fn() => $frames()->logo() !== null,
        ];
        yield 'MailFrameStore removeLogo' => [
            static fn() => $frames()->saveLogo(self::logo()),
            static fn() => $frames()->removeLogo(),
            static fn() => $frames()->logo() !== null,
        ];
        yield 'MailTemplates edit' => [
            $nothing,
            static fn() => $templates()->edit(self::TEMPLATE, 'Ahoi {{club_name}}', '<p>Moin von {{club_name}}</p>'),
            $template,
        ];
        yield 'MailTemplates reset' => [
            static fn() => $templates()->edit(self::TEMPLATE, 'Ahoi {{club_name}}', '<p>Moin von {{club_name}}</p>'),
            static fn() => $templates()->reset(self::TEMPLATE),
            $template,
        ];
        yield 'MailService retry' => [
            $failedMail,
            static fn(int $id) => $mails()->retry($id),
            $mailState,
        ];
        yield 'MailService retryFailed' => [
            $failedMail,
            static fn() => $mails()->retryFailed(),
            $mailState,
        ];
    }

    /**
     * @param Closure(): mixed      $prepare
     * @param Closure(mixed): mixed $step
     * @param Closure(mixed): mixed $state
     */
    #[Test]
    #[DataProvider('steps')]
    public function SEC_23_Rights(Closure $prepare, Closure $step, Closure $state): void
    {
        $container = self::getContainer();
        $prepared = ActsAs::bySystem($container, $prepare);
        $before = ActsAs::bySystem($container, static fn(): mixed => $state($prepared));

        ActsAs::account($container, 'ohne-recht');
        $refused = null;
        try {
            $step($prepared);
        } catch (AccessDeniedException $caught) {
            $refused = $caught;
        }
        self::assertNotNull($refused, 'An account without the right was served.');
        self::assertEquals($before, ActsAs::bySystem($container, static fn(): mixed => $state($prepared)), 'The refused step changed something.');

        ActsAs::account($container, 'mit-recht', [self::RIGHT]);
        $step($prepared);
        self::assertNotEquals($before, ActsAs::bySystem($container, static fn(): mixed => $state($prepared)), 'An account with the right was not served.');
    }

    private static function logo(): UploadedFile
    {
        return self::upload('logo.png', (string) base64_decode(MailBuildTest::LOGO_PNG, true));
    }
}
