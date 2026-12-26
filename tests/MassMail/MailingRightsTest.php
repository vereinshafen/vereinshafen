<?php

namespace Vereinshafen\Core\Tests\MassMail;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MassMailModule;
use Vereinshafen\MassMail\RecipientSelection;

/** Drafts, sending, stopping and deleting mass mails need mass_mail.send. */
final class MailingRightsTest extends MassMailTestCase
{
    use MassMailTables;

    /** @return iterable<string, array{string, Closure(ContainerInterface): void, bool}> the method, who acts, whether it is served */
    public static function callers(): iterable
    {
        $configurer = static function (ContainerInterface $container): void {
            ActsAs::account($container, 'einrichter', [MassMailModule::CONFIGURE]);
        };
        $sender = static function (ContainerInterface $container): void {
            ActsAs::account($container, 'schriftwart', [MassMailModule::SEND]);
        };

        foreach (['saveDraft', 'keepDraft', 'deleteDraft', 'send', 'stop', 'delete'] as $method) {
            yield $method . ' by an account holding only mass_mail.configure' => [$method, $configurer, false];
            yield $method . ' by an account holding mass_mail.send' => [$method, $sender, true];
        }
        yield 'saveDraft by nobody' => ['saveDraft', static function (ContainerInterface $container): void {
            ActsAs::nobody($container);
        }, false];
        yield 'delete by the system' => ['delete', static function (ContainerInterface $container): void {
            ActsAs::system($container);
        }, true];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_27_Rights(string $method, Closure $actAs, bool $served): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $state = match ($method) {
            'stop' => MailingState::Sending,
            'delete' => MailingState::Done,
            default => MailingState::Draft,
        };
        $mailing = self::storeMailing('Sommerfest', 'Moin {{first_name}}', $state);
        $id = (int) $mailing->getId();
        if ($method === 'stop') {
            self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        }
        $before = self::massMailState();
        $service = self::service(MailingService::class);
        $actAs(self::getContainer());

        $refused = false;
        try {
            match ($method) {
                'saveDraft' => $service->saveDraft(null, 'Ansegeln', 'Moin', new RecipientSelection(true)),
                'keepDraft' => $service->keepDraft($id, 'Ansegeln', 'Moin', new RecipientSelection(true)),
                'deleteDraft' => $service->deleteDraft($id),
                'send' => $service->send($id),
                'stop' => $service->stop($id),
                default => $service->delete($id),
            };
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if ($served) {
            self::assertFalse($refused, 'The call was refused.');
            self::assertNotSame($before, self::massMailState(), 'The served call changed nothing.');

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($before, self::massMailState(), 'The refused call changed something.');
    }
}
